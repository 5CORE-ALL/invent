/**
 * Partner Home price-file upload.
 * Invoked by WayfairBrowserUploadService with a JSON payload path.
 * Does not print credentials. Does not bypass MFA or CAPTCHA.
 */
const fs = require('fs');

function emit(payload) {
  process.stdout.write(JSON.stringify(payload) + '\n');
}

function scrub(text) {
  return String(text || '')
    .replace(/(password|passwd|client_secret|access_token|authorization|cookie)\s*[=:]\s*\S+/gi, '$1=[redacted]')
    .slice(0, 500);
}

async function main() {
  const payloadPath = process.argv[2];
  if (!payloadPath || !fs.existsSync(payloadPath)) {
    emit({ state: 'failed', retryable: false, message: 'Browser upload payload is missing.' });
    return;
  }

  const input = JSON.parse(fs.readFileSync(payloadPath, 'utf8'));
  let playwright;
  try {
    playwright = require(require('path').join(__dirname, 'node_modules', 'playwright'));
  } catch (error) {
    emit({
      state: 'failed',
      retryable: false,
      message: 'Playwright is not installed. From scripts/wayfair run: npm install && npx playwright install chromium',
    });
    return;
  }

  let scheduleClicked = false;
  const browser = await playwright.chromium.launch({ headless: true });
  const context = await browser.newContext({
    viewport: { width: 1440, height: 900 },
  });
  const page = await context.newPage();
  page.setDefaultTimeout(input.timeoutMs || 120000);
  const shot = async (label) => {
    const file = `${input.screenshotDir}/upload-${input.uploadId}-${label}-${Date.now()}.png`;
    try {
      await page.screenshot({ path: file, fullPage: true });
      return file;
    } catch (error) {
      return null;
    }
  };

  try {
    await page.goto(input.portalUrl, { waitUntil: 'domcontentloaded' });
    const passwordField = page.locator(input.selectors.password).first();
    await passwordField.waitFor({ state: 'visible', timeout: 30000 }).catch(() => {});

    if (await needsManualAuth(page)) {
      const screenshot = await shot('auth');
      emit({
        state: 'auth_required',
        retryable: false,
        screenshot,
        message: 'Wayfair is asking for MFA or CAPTCHA. Unattended upload stopped. Approve a Wayfair authentication method before retrying.',
      });
      return;
    }

    if (await passwordField.count()) {
      const userField = page.locator(input.selectors.username).first();
      if (await userField.count()) {
        await userField.fill(input.username);
      }
      await passwordField.fill(input.password);
      const clicked = await clickLogin(page, input.selectors.submit_login);
      if (!clicked) {
        const screenshot = await shot('no-login-button');
        emit({
          state: 'failed',
          retryable: false,
          screenshot,
          message: 'Partner Home login form was open, but the Log In control was not found.',
        });
        return;
      }
      await page.waitForURL((url) => !String(url).includes('/auth/realms/'), { timeout: 30000 }).catch(() => {});
      await page.waitForTimeout(2000);
    }

    input.password = '';

    if (page.url().includes('/auth/realms/')) {
      const screenshot = await shot('login-rejected');
      const alertText = await page.locator('.alert-error, .pf-c-alert, #input-error, .kc-feedback-text').innerText().catch(() => '');
      emit({
        state: 'failed',
        retryable: false,
        screenshot,
        message: scrub(alertText) || 'Partner Home did not leave the sign-in page after Log In.',
      });
      return;
    }

    if (await needsManualAuth(page)) {
      const screenshot = await shot('auth');
      emit({
        state: 'auth_required',
        retryable: false,
        screenshot,
        message: 'Wayfair requires manual authentication after login. MFA/CAPTCHA was not bypassed.',
      });
      return;
    }

    if (input.autoSubmit) {
      await startNewCostChange(page, input.autoSubmit);
    } else {
      await page.goto(input.uploadUrl, { waitUntil: 'domcontentloaded' });
    }
    if (page.url().includes('/auth/realms/')) {
      const screenshot = await shot('session-lost');
      emit({
        state: 'failed',
        retryable: true,
        screenshot,
        message: 'Partner Home sent the browser back to sign-in before the cost-change page opened.',
      });
      return;
    }
    const importLabel = (input.selectors && input.selectors.import_button) || 'Import Product Spreadsheet';
    const importButton = page.getByRole('button', { name: importLabel });
    await importButton.first().waitFor({ state: 'visible', timeout: 30000 }).catch(() => {});
    if (!(await importButton.count())) {
      const fileInput = page.locator((input.selectors && input.selectors.file) || 'input[type="file"]').first();
      if (!(await fileInput.count())) {
        const screenshot = await shot('no-file-input');
        emit({
          state: 'failed',
          retryable: false,
          screenshot,
          message: 'Import Product Spreadsheet was not found. Open the New Cost Change Select Products page and set WAYFAIR_UPLOAD_URL to that address.',
        });
        return;
      }
      await fileInput.setInputFiles(input.filePath);
    } else {
      await importButton.first().click();
      await attachSpreadsheet(page, input.filePath);
    }
    await page.waitForTimeout(2500);

    if (input.autoSubmit) {
      await autoSubmit(page, input, shot, (flag) => { scheduleClicked = flag; });
      return;
    }

    const bodyText = ((await page.locator('body').innerText().catch(() => '')) || '').toLowerCase();
    const needles = String(input.confirmationText || '')
      .split(',')
      .map((part) => part.trim().toLowerCase())
      .filter(Boolean);
    const onAdjustDetails = bodyText.includes('adjust details') && bodyText.includes('new base cost');
    const confirmed = onAdjustDetails || needles.some((needle) => bodyText.includes(needle));
    const referenceMatch = bodyText.match(/(?:reference|confirmation|batch)\s*[:#]?\s*([a-z0-9-]{4,})/i);

    if (onAdjustDetails) {
      // The import only fills a draft cost change. Nothing reaches Wayfair's prices until Confirm Details,
      // Review and Submit are done, and this script never clicks them. Report that honestly instead of
      // "processing", which sat in that state forever.
      emit({
        state: 'imported_draft',
        reference: referenceMatch ? referenceMatch[1] : null,
        message: 'The spreadsheet was imported into a Partner Home cost-change draft (Adjust Details), but it was NOT submitted. '
          + 'Prices are not applied until Confirm Details, Review and Submit are completed in Partner Home.',
      });
      return;
    }

    if (confirmed) {
      emit({
        state: 'processing',
        reference: referenceMatch ? referenceMatch[1] : null,
        message: 'Wayfair accepted the file submission. Processing is not confirmed until a status page is configured.',
      });
      return;
    }

    const screenshot = await shot('unconfirmed');
    emit({
      state: 'failed',
      retryable: true,
      screenshot,
      message: 'Wayfair did not show an upload confirmation. Check WAYFAIR_UPLOAD_URL and the confirmation text.',
    });
  } catch (error) {
    const screenshot = await shot('error');
    const message = scrub(error && error.message ? error.message : 'Browser crashed');
    if (scheduleClicked) {
      // Schedule was already pressed: never let the job retry (and double-submit) after this point.
      emit({
        state: 'scheduled_unconfirmed',
        screenshot,
        message: 'Schedule was clicked but the browser failed before Wayfair confirmed it: ' + message
          + '. Check Partner Home > Pricing Home > Cost Changes before re-running.',
      });
      return;
    }
    emit({
      state: 'failed',
      retryable: /timeout|closed|crash|net::/i.test(message),
      screenshot,
      message,
    });
  } finally {
    input.password = '';
    await browser.close();
  }
}

const ROW_SELECTOR = 'tr, [role="row"]';
// Messages Wayfair prints inside a product row when it will not accept the new base cost.
const ROW_ERROR = /less than or equal to MAP|not go into effect|must be|can ?not|invalid|not allowed|exceed/i;

/**
 * Select Change step of a brand-new cost-change project (the projectId in WAYFAIR_UPLOAD_URL goes stale).
 * Ends on Select Products, where Import Product Spreadsheet is available.
 */
async function startNewCostChange(page, cfg) {
  await page.goto(cfg.newChangeUrl, { waitUntil: 'domcontentloaded' });
  const reasonLabel = page.getByText('Cost Change Reason').first();
  await reasonLabel.waitFor({ state: 'visible', timeout: 45000 });
  await page.locator('text=Cost Change Reason').first().click({ force: true });
  await page.waitForTimeout(1000);
  const option = page.locator('li[role="option"]').filter({ hasText: cfg.reason }).first();
  await option.waitFor({ state: 'visible', timeout: 20000 });
  await option.click({ force: true });
  await page.waitForTimeout(1000);
  await page.getByRole('button', { name: /Save\s*&\s*Continue/i }).first().click();
  await page.getByRole('button', { name: 'Import Product Spreadsheet' }).first()
    .waitFor({ state: 'visible', timeout: 60000 });
}

async function bodyText(page) {
  return ((await page.locator('body').innerText().catch(() => '')) || '').replace(/\s+/g, ' ');
}

async function productCount(page) {
  const match = (await bodyText(page)).match(/(\d[\d,]*)\s+Products?\b/);
  return match ? parseInt(match[1].replace(/,/g, ''), 10) : null;
}

/** The "N Products" counter lags behind Remove clicks; wait until it stops changing. */
async function stableProductCount(page) {
  let last = await productCount(page);
  let same = 0;
  for (let i = 0; i < 30 && same < 3; i++) {
    await page.waitForTimeout(1000);
    const now = await productCount(page);
    same = now === last ? same + 1 : 0;
    last = now;
  }

  return last;
}

function uniqueRemoved(list) {
  const seen = new Set();

  return list.filter((row) => {
    const key = `${row.sku}|${row.reason}`;
    if (seen.has(key)) {
      return false;
    }
    seen.add(key);

    return true;
  });
}

async function showMoreRows(page) {
  try {
    await page.locator('[data-enzyme-id="page-size-select-controlButton"]').first().click({ force: true, timeout: 5000 });
    await page.waitForTimeout(800);
    const hundred = page.getByText('100', { exact: true }).first();
    if (await hundred.count()) {
      await hundred.click({ force: true });
      await page.waitForTimeout(3000);
    }
  } catch (error) {
    // The default page size of 10 still works, it just takes more pages.
  }
}

/** Remove every row on the current page that Wayfair flags. */
async function removeFlaggedOnPage(page, removed) {
  let misses = 0;
  for (let guard = 0; guard < 3000; guard++) {
    const rows = page.locator(ROW_SELECTOR)
      .filter({ has: page.getByRole('button', { name: /^Remove$/ }) })
      .filter({ hasText: ROW_ERROR });
    if (!(await rows.count())) {
      return;
    }
    const row = rows.first();
    const lines = ((await row.innerText().catch(() => '')) || '').split('\n').map((l) => l.trim()).filter(Boolean);
    const sku = lines.find((l) => !l.startsWith('$') && !ROW_ERROR.test(l)) || '?';
    const reason = lines.find((l) => ROW_ERROR.test(l)) || 'flagged by Wayfair';
    try {
      const handle = await row.elementHandle({ timeout: 8000 });
      const before = await handle.evaluate((el) => el.innerText);
      await row.getByRole('button', { name: /^Remove$/ }).first().click({ timeout: 8000 });
      // Wait until that row is really gone (or re-rendered as another product) so it is never clicked twice.
      await page.waitForFunction(
        ([el, text]) => !el.isConnected || el.innerText !== text,
        [handle, before],
        { timeout: 10000 }
      ).catch(() => {});
    } catch (error) {
      // The message can disappear (Wayfair revalidates) between finding the row and clicking it.
      misses++;
      if (misses > 6) {
        return;
      }
      await page.waitForTimeout(1000);
      continue;
    }
    removed.push({ sku: sku.slice(0, 80), reason: reason.slice(0, 160) });
    await page.waitForTimeout(350);
  }
}

async function firstRowText(page) {
  return ((await page.locator(ROW_SELECTOR).filter({ has: page.getByRole('button', { name: /^Remove$/ }) }).first().innerText().catch(() => '')) || '').slice(0, 120);
}

async function isDisabled(locator) {
  return (await locator.isDisabled().catch(() => false))
    || (await locator.getAttribute('aria-disabled').catch(() => null)) === 'true';
}

async function goFirstPage(page) {
  const previous = page.locator('[data-enzyme-id="paginationPreviousPageLink"]').first();
  for (let i = 0; i < 400; i++) {
    if (!(await previous.count()) || (await isDisabled(previous))) {
      return;
    }
    await previous.evaluate((el) => el.click());
    await page.waitForTimeout(500);
  }
}

/** Walk every page of the table, removing the rows Wayfair flags. */
async function removeFlaggedRows(page) {
  const removed = [];
  await goFirstPage(page);
  const next = page.locator('[data-enzyme-id="paginationNextPageLink"]').first();
  for (let pageNo = 0; pageNo < 500; pageNo++) {
    await removeFlaggedOnPage(page, removed);
    if (!(await next.count()) || (await isDisabled(next))) {
      break;
    }
    const before = await firstRowText(page);
    // DOM click: the sticky Confirm Details footer covers the pagination links.
    await next.evaluate((el) => el.click());
    await page.waitForTimeout(900);
    if ((await firstRowText(page)) === before) {
      break;
    }
  }
  await goFirstPage(page);

  return removed;
}

async function autoSubmit(page, input, shot, markScheduleClicked) {
  const cfg = input.autoSubmit;
  const draft = (message, extra = {}) => ({ state: 'imported_draft', message, ...extra });

  // Wait for the import to finish loading into Adjust Details.
  let loaded = false;
  for (let i = 0; i < 120; i++) {
    const text = await bodyText(page);
    if (/Adjust Details/.test(text) && /New Base Cost/i.test(text) && (await productCount(page))) {
      loaded = true;
      break;
    }
    await page.waitForTimeout(1000);
  }
  if (!loaded) {
    emit(draft('The spreadsheet was imported but Adjust Details never listed any products. Nothing was submitted.', { screenshot: await shot('import-empty') }));
    return;
  }

  const imported = await productCount(page);
  await showMoreRows(page);
  // Row validation messages render a moment after the table, so scan again after each Confirm attempt.
  const removed = [];
  let remainingCount = imported;
  let reachedReview = false;
  for (let attempt = 0; attempt < 4 && !reachedReview; attempt++) {
    await page.waitForTimeout(attempt === 0 ? 4000 : 2000);
    removed.push(...(await removeFlaggedRows(page)));
    // A flagged row can be clicked twice before the table repaints, so count from the page, not from the clicks.
    const left = removed.length ? await stableProductCount(page) : imported;
    remainingCount = left;
    const removedCount = removed.length ? Math.max(0, (imported || 0) - (left || 0)) : 0;
    const base = Math.max(imported || 0, cfg.expectedRows || 0, 1);
    const removedPercent = (removedCount / base) * 100;
    if (removedPercent > cfg.maxRemovedPercent) {
      emit(draft(`Wayfair flagged ${removedCount} of ${imported} rows (${Math.round(removedPercent)}%), above the ${cfg.maxRemovedPercent}% safety limit. `
        + 'Nothing was submitted; review the draft in Partner Home.', { removed: uniqueRemoved(removed), screenshot: await shot('too-many-flagged') }));
      return;
    }
    if ((left || 0) <= 0) {
      emit(draft('Every imported row was flagged by Wayfair, so nothing was submitted.', { removed: uniqueRemoved(removed), screenshot: await shot('all-flagged') }));
      return;
    }

    const confirm = page.getByRole('button', { name: 'Confirm Details' }).first();
    for (let i = 0; i < 60 && (await confirm.isDisabled().catch(() => true)); i++) {
      await page.waitForTimeout(1000);
    }
    if (await confirm.isDisabled().catch(() => true)) {
      continue;
    }
    await confirm.click();
    try {
      await page.waitForURL(/review-cost-change/, { timeout: attempt === 3 ? 180000 : 60000 });
      reachedReview = true;
    } catch (error) {
      // Typically a "Unable to update cost change project" toast caused by a row that was not flagged yet.
    }
  }
  if (!reachedReview) {
    emit(draft('Confirm Details did not reach the Review step. Nothing was submitted.', { removed: uniqueRemoved(removed), screenshot: await shot('confirm-stuck') }));
    return;
  }
  const remaining = remainingCount || 0;
  await page.getByRole('button', { name: /^Schedule$/ }).first().waitFor({ state: 'visible', timeout: 60000 });
  await page.waitForTimeout(1500);

  const reviewText = await bodyText(page);
  const project = (reviewText.match(/Project\s*#\s*(\d+)/i) || [])[1] || null;
  const reviewCount = parseInt(((reviewText.match(/#\s*of Products Included\s*(\d+)/i) || [])[1]) || '0', 10);
  if (!reviewCount) {
    emit(draft('The Review step did not show any products. Nothing was submitted.', { reference: project, removed: uniqueRemoved(removed), screenshot: await shot('review-empty') }));
    return;
  }
  if (reviewCount !== remaining) {
    emit(draft(`The Review step lists ${reviewCount} products but ${remaining} were expected. Nothing was submitted.`, {
      reference: project, removed: uniqueRemoved(removed), screenshot: await shot('review-mismatch'),
    }));
    return;
  }

  if (cfg.dryRun) {
    emit(draft(`Dry run: reached the Review step for project #${project} with ${reviewCount} products (${uniqueRemoved(removed).length} flagged rows removed). Schedule was NOT clicked.`, {
      reference: project, removed: uniqueRemoved(removed), products: reviewCount, screenshot: await shot('dry-run-review'),
    }));
    return;
  }

  await page.getByRole('button', { name: /^Schedule$/ }).first().click();
  markScheduleClicked(true);
  await page.waitForTimeout(2500);

  // Some Partner Home versions ask for a last confirmation in a dialog.
  const dialog = page.locator('[role="dialog"], [role="alertdialog"]').first();
  if (await dialog.count()) {
    const confirmDialog = dialog.getByRole('button', { name: /^(Confirm|Yes|Submit|Schedule|OK|Continue)$/i }).first();
    if (await confirmDialog.count()) {
      await confirmDialog.click();
    }
  }

  for (let i = 0; i < 90; i++) {
    const text = await bodyText(page);
    const left = !/review-cost-change/.test(page.url());
    const stillReview = /Review Cost Change/i.test(text) && /Return To Drafts/i.test(text) && /Schedule/.test(text);
    if (left || (!stillReview && /scheduled|submitted|success|has been (created|scheduled|submitted)/i.test(text))) {
      emit({
        state: 'success',
        reference: project,
        removed: uniqueRemoved(removed),
        products: reviewCount,
        message: `Cost change project #${project} was scheduled on Wayfair with ${reviewCount} products`
          + (removed.length ? ` (${uniqueRemoved(removed).length} flagged rows left out).` : '.'),
      });
      return;
    }
    await page.waitForTimeout(1000);
  }

  emit({
    state: 'scheduled_unconfirmed',
    reference: project,
    removed: uniqueRemoved(removed),
    screenshot: await shot('schedule-unconfirmed'),
    message: `Schedule was clicked for project #${project}, but Partner Home did not show a recognisable confirmation. Check Pricing Home > Cost Changes.`,
  });
}

async function attachSpreadsheet(page, filePath) {
  await page.getByText('Upload Product Details').first().waitFor({ state: 'visible', timeout: 20000 });
  const fileInput = page.locator('input[type="file"]');
  if (await fileInput.count()) {
    await fileInput.first().setInputFiles(filePath);
  } else {
    const chooserPromise = page.waitForEvent('filechooser', { timeout: 20000 });
    await page.getByText(/click to browse/i).click();
    const chooser = await chooserPromise;
    await chooser.setFiles(filePath);
  }

  let panel = page.getByText('Maximum file size is 25 MB').first();
  let button = null;
  for (let depth = 0; depth < 8; depth++) {
    panel = panel.locator('xpath=..');
    const candidate = panel.getByRole('button', { name: /^Continue$/ });
    if (await candidate.count() === 1) {
      button = candidate;
      break;
    }
  }
  if (!button) {
    throw new Error('Upload dialog opened, but its Continue button was not found. The cost-change wizard was not advanced.');
  }
  for (let attempt = 0; attempt < 40; attempt++) {
    if (!(await button.isDisabled().catch(() => true))) {
      break;
    }
    await page.waitForTimeout(500);
  }
  if (await button.isDisabled()) {
    throw new Error('The spreadsheet was attached, but the upload dialog Continue button stayed disabled.');
  }
  await button.click();
  await page.getByText('Upload Product Details').first().waitFor({ state: 'hidden', timeout: 90000 }).catch(() => {});
}

async function clickLogin(page, selector) {
  const candidates = ['#kc-login', 'input[name="login"]', selector, 'input[type="submit"]'].filter(Boolean);
  for (const candidate of candidates) {
    const locator = page.locator(candidate).first();
    if (await locator.count()) {
      await locator.click();
      return true;
    }
  }
  const byRole = page.getByRole('button', { name: /^log in$/i }).first();
  if (await byRole.count()) {
    await byRole.click();
    return true;
  }
  return false;
}

async function needsManualAuth(page) {
  const text = ((await page.locator('body').innerText().catch(() => '')) || '').toLowerCase();
  return /captcha|one-time code|verification code|authenticator|two-factor|two-step|multi-factor/.test(text);
}

main().catch((error) => {
  emit({ state: 'failed', retryable: true, message: scrub(error && error.message) });
  process.exitCode = 1;
});
