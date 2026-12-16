/**
 * Partner Home Inventory Management > "Export Inventory" > "All Inventory" CSV download.
 * Invoked by WayfairInventoryExportService with a JSON payload path.
 *
 * READ ONLY. It opens the export drawer, keeps the "All Inventory" export selected and presses Export.
 * It never opens "Submit Inventory", never imports a file and never types a quantity.
 * Does not print credentials. Does not bypass MFA or CAPTCHA.
 */
const fs = require('fs');
const path = require('path');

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
    emit({ state: 'failed', retryable: false, message: 'Inventory export payload is missing.' });
    return;
  }

  const input = JSON.parse(fs.readFileSync(payloadPath, 'utf8'));
  let playwright;
  try {
    playwright = require(path.join(__dirname, 'node_modules', 'playwright'));
  } catch (error) {
    emit({
      state: 'failed',
      retryable: false,
      message: 'Playwright is not installed. From scripts/wayfair run: npm install && npx playwright install chromium',
    });
    return;
  }

  const browser = await playwright.chromium.launch({ headless: true });
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, acceptDownloads: true });
  const page = await context.newPage();
  page.setDefaultTimeout(input.timeoutMs || 120000);
  const shot = async (label) => {
    const file = `${input.screenshotDir}/inventory-export-${label}-${Date.now()}.png`;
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
      emit({ state: 'auth_required', retryable: false, screenshot: await shot('auth'), message: 'Wayfair is asking for MFA or CAPTCHA. Unattended export stopped.' });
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
        emit({ state: 'failed', retryable: false, screenshot: await shot('no-login-button'), message: 'Partner Home login form was open, but the Log In control was not found.' });
        return;
      }
      await page.waitForURL((url) => !String(url).includes('/auth/realms/'), { timeout: 30000 }).catch(() => {});
      await page.waitForTimeout(2000);
    }
    input.password = '';

    if (page.url().includes('/auth/realms/')) {
      const alertText = await page.locator('.alert-error, .pf-c-alert, #input-error, .kc-feedback-text').innerText().catch(() => '');
      emit({ state: 'failed', retryable: false, screenshot: await shot('login-rejected'), message: scrub(alertText) || 'Partner Home did not leave the sign-in page after Log In.' });
      return;
    }
    if (await needsManualAuth(page)) {
      emit({ state: 'auth_required', retryable: false, screenshot: await shot('auth'), message: 'Wayfair requires manual authentication after login. MFA/CAPTCHA was not bypassed.' });
      return;
    }

    await page.goto(input.exportUrl, { waitUntil: 'domcontentloaded' });
    if (page.url().includes('/auth/realms/')) {
      emit({ state: 'failed', retryable: true, screenshot: await shot('session-lost'), message: 'Partner Home sent the browser back to sign-in before the inventory page opened.' });
      return;
    }

    const open = page.getByRole('button', { name: /^Export Inventory$/ }).first();
    await open.waitFor({ state: 'visible', timeout: 45000 }).catch(() => {});
    if (!(await open.count())) {
      emit({ state: 'failed', retryable: false, screenshot: await shot('no-export-control'), message: '"Export Inventory" was not found on the Partner Home inventory page.' });
      return;
    }
    await open.click();

    const drawer = page.locator('[role="dialog"]').first();
    await drawer.waitFor({ state: 'visible', timeout: 20000 }).catch(() => {});
    // The unfiltered "All Inventory" CSV: the only export this script may trigger.
    const allInventory = drawer.locator('input[type="radio"][value="DOWNLOAD_INVENTORY_ALL"]').first();
    if (!(await allInventory.count())) {
      emit({ state: 'failed', retryable: false, screenshot: await shot('no-all-inventory'), message: 'The "All Inventory" export option was not found in the Export Inventory drawer.' });
      return;
    }
    await allInventory.check({ force: true });

    const exportButton = drawer.locator('[data-test-id="export-button"]').first();
    if (!(await exportButton.count())) {
      emit({ state: 'failed', retryable: false, screenshot: await shot('no-export-button'), message: 'The Export button was not found in the Export Inventory drawer.' });
      return;
    }

    let download = null;
    try {
      [download] = await Promise.all([
        page.waitForEvent('download', { timeout: input.timeoutMs || 120000 }),
        exportButton.click(),
      ]);
    } catch (error) {
      download = null;
    }
    if (!download) {
      emit({ state: 'failed', retryable: true, screenshot: await shot('no-download'), message: 'Export was pressed but no file download started.' });
      return;
    }

    fs.mkdirSync(path.dirname(input.savePath), { recursive: true });
    await download.saveAs(input.savePath);
    const size = fs.existsSync(input.savePath) ? fs.statSync(input.savePath).size : 0;
    if (size < 512) {
      emit({ state: 'failed', retryable: true, screenshot: await shot('empty-download'), message: `The downloaded inventory export is only ${size} bytes.` });
      return;
    }

    emit({ state: 'success', path: input.savePath, bytes: size, filename: download.suggestedFilename(), message: 'Partner Home inventory export downloaded.' });
  } catch (error) {
    const message = scrub(error && error.message ? error.message : 'Browser crashed');
    emit({ state: 'failed', retryable: /timeout|closed|crash|net::/i.test(message), screenshot: await shot('error'), message });
  } finally {
    input.password = '';
    await browser.close();
  }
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
