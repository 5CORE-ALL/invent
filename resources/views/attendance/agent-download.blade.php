@extends('layouts.vertical', ['title' => $title ?? 'Desktop Agent'])

@section('css')
<style>
    .da-hero {
        border: 1px solid rgba(0,0,0,.08);
        border-radius: 16px;
        background: linear-gradient(135deg, #eff6ff 0%, #f8fafc 55%, #fff 100%);
        padding: 2rem 2rem 1.75rem;
        overflow: hidden;
        position: relative;
    }
    .da-hero::after {
        content: '';
        position: absolute;
        right: -40px;
        top: -40px;
        width: 200px;
        height: 200px;
        border-radius: 50%;
        background: rgba(37, 99, 235, .08);
        pointer-events: none;
    }
    .da-hero h1 {
        font-size: 1.65rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: .5rem;
    }
    .da-hero .lead {
        color: #475569;
        font-size: .95rem;
        max-width: 42rem;
        margin-bottom: 1.25rem;
    }
    .da-badge {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        font-size: .72rem;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #1d4ed8;
        background: #dbeafe;
        border-radius: 999px;
        padding: .25rem .65rem;
        margin-bottom: .75rem;
    }
    .da-download-btn {
        display: inline-flex;
        align-items: center;
        gap: .5rem;
        font-weight: 600;
        padding: .65rem 1.35rem;
        border-radius: 10px;
        font-size: .95rem;
    }
    .da-meta {
        font-size: .78rem;
        color: #64748b;
        margin-top: .75rem;
    }
    .da-card {
        border: 1px solid rgba(0,0,0,.08);
        border-radius: 12px;
        background: #fff;
        height: 100%;
        padding: 1.25rem;
    }
    .da-card h3 {
        font-size: .95rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 1rem;
    }
    .da-steps { list-style: none; padding: 0; margin: 0; }
    .da-step {
        display: flex;
        gap: .85rem;
        padding-bottom: 1.1rem;
        margin-bottom: 1.1rem;
        border-bottom: 1px solid #f1f5f9;
    }
    .da-step:last-child {
        padding-bottom: 0;
        margin-bottom: 0;
        border-bottom: 0;
    }
    .da-step-num {
        flex-shrink: 0;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        background: #2563eb;
        color: #fff;
        font-size: .8rem;
        font-weight: 700;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .da-step-title {
        font-weight: 600;
        font-size: .88rem;
        color: #0f172a;
        margin-bottom: .2rem;
    }
    .da-step-desc {
        font-size: .8rem;
        color: #64748b;
        line-height: 1.45;
        margin: 0;
    }
    .da-url-box {
        display: flex;
        align-items: center;
        gap: .5rem;
        margin-top: .5rem;
        padding: .45rem .65rem;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        font-size: .78rem;
        color: #334155;
        word-break: break-all;
    }
    .da-url-box code { color: #1d4ed8; font-weight: 600; }
    .da-feature {
        display: flex;
        gap: .75rem;
        align-items: flex-start;
        margin-bottom: .85rem;
    }
    .da-feature:last-child { margin-bottom: 0; }
    .da-feature-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
    }
    .da-feature-icon.green { background: #dcfce7; color: #16a34a; }
    .da-feature-icon.blue { background: #dbeafe; color: #2563eb; }
    .da-feature-icon.amber { background: #fef3c7; color: #d97706; }
    .da-feature-icon.slate { background: #f1f5f9; color: #475569; }
    .da-feature-title { font-size: .85rem; font-weight: 600; color: #0f172a; }
    .da-feature-desc { font-size: .76rem; color: #64748b; margin: 0; }
    .da-note {
        border-radius: 12px;
        border: 1px solid #bfdbfe;
        background: #eff6ff;
        padding: 1rem 1.15rem;
        font-size: .82rem;
        color: #1e40af;
    }
    .da-faq-item {
        border-bottom: 1px solid #f1f5f9;
        padding: .85rem 0;
    }
    .da-faq-item:last-child { border-bottom: 0; padding-bottom: 0; }
    .da-faq-q { font-weight: 600; font-size: .84rem; color: #0f172a; margin-bottom: .25rem; }
    .da-faq-a { font-size: .78rem; color: #64748b; margin: 0; line-height: 1.5; }
    .da-unavailable {
        border-radius: 10px;
        border: 1px dashed #cbd5e1;
        background: #f8fafc;
        padding: .85rem 1rem;
        font-size: .82rem;
        color: #64748b;
    }
    .da-badge.warn { color: #9a3412; background: #ffedd5; }
    .da-badge.ok { color: #166534; background: #dcfce7; }
    .da-hero.update {
        background: linear-gradient(135deg, #fff7ed 0%, #f8fafc 55%, #fff 100%);
        border-color: #fdba74;
    }
    .da-update-box {
        margin-top: 1rem;
        padding: .85rem 1rem;
        border-radius: 12px;
        background: #fff7ed;
        border: 1px solid #fdba74;
        font-size: .82rem;
        color: #9a3412;
        max-width: 36rem;
        position: relative;
        z-index: 1;
    }
    .da-download-btn.btn-warning { color: #1c1917; }
    a.btn.da-mac-btn {
        background: #111827;
        border-color: #111827;
        color: #fff;
        font-weight: 600;
    }
    a.btn.da-mac-btn:hover,
    a.btn.da-mac-btn:focus {
        background: #1f2937;
        border-color: #1f2937;
        color: #fff;
    }
    a.btn.da-mac-btn[aria-busy="true"] { opacity: .75; pointer-events: none; }
    .mac-dl-status { font-size: .8rem; margin-top: .4rem; min-height: 1.1em; }
    .mac-dl-status.loading { color: #1d4ed8; }
    .mac-dl-status.ok { color: #166534; }
    .mac-dl-status.err { color: #b91c1c; }
    .da-mac-card {
        border-color: #d1d5db;
        background: linear-gradient(135deg, #f8fafc 0%, #fff 62%);
    }
</style>
@endsection

@section('content')
@php
    $hasInstalled = !empty($agent_has_installed);
    $needsUpdate = !empty($agent_update_available);
    $upToDate = !empty($agent_up_to_date);
@endphp
<div class="container-fluid">
    @if(session('success'))
        <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
    @endif
    <div class="da-hero mb-4 {{ $needsUpdate ? 'update' : '' }}">
        @if($needsUpdate)
            <span class="da-badge warn"><i class="ri-error-warning-line"></i> Update required · Latest v{{ $agent_latest_version }}</span>
            <h1>Update your installed 5Core Attendance</h1>
            <p class="lead mb-0">
                We detected your PC already has the desktop app
                @if(!empty($agent_installed_version))
                    (installed <strong>v{{ $agent_installed_version }}</strong>)
                @endif.
                Download the update and run it — it replaces the existing app.
                It does <strong>not</strong> install a second copy.
            </p>
        @elseif($upToDate)
            <span class="da-badge ok"><i class="ri-checkbox-circle-line"></i> Up to date · v{{ $agent_installed_version }}</span>
            <h1>5Core Attendance — Desktop App</h1>
            <p class="lead mb-0">
                Your installed app is current (v{{ $agent_installed_version }}).
                You only need to download again if you moved to a new PC.
            </p>
        @else
            <span class="da-badge"><i class="ri-computer-line"></i> Windows &amp; Mac · v{{ $agent_version }}</span>
            <h1>5Core Attendance — Desktop App</h1>
            <p class="lead mb-0">
                Install this small app on your work computer to clock in, track your work time, and stay connected with your team.
                It runs quietly in the system tray while you work.
            </p>
        @endif

        @php
            // Mac users see the Mac download first; the Windows .exe is pushed below and labelled.
            $macFirst = !empty($agent_is_mac) && !empty($mac_downloads);
        @endphp
        <div class="mt-3 position-relative d-flex flex-column" style="z-index:1">
          <div class="{{ $macFirst ? 'order-2 mt-4 pt-3 border-top' : '' }}">
            @if($macFirst)
                <div class="da-meta mb-2"><strong>Windows PC only</strong> — this is an .exe and will not run on a Mac.</div>
            @endif
            @if($download_available)
                @if($needsUpdate)
                    <a href="{{ $download_url }}" class="btn btn-warning da-download-btn">
                        <i class="ri-download-cloud-2-line" style="font-size:1.2rem"></i>
                        Update installed app (v{{ $agent_latest_version }})
                    </a>
                    <button type="button" class="btn btn-outline-secondary da-download-btn ms-2" onclick="window.showAttendanceAgentUpdateModal && window.showAttendanceAgentUpdateModal()">
                        How to update
                    </button>
                    <div class="da-update-box">
                        <strong>Run the installer as-is.</strong>
                        You do not need to quit the app first — the installer closes it and updates the same install (same Start Menu entry). It does not add a second copy.
                    </div>
                    @unless(\App\Support\AttendanceAgentRelease::requiresUpdate($agent_installed_version))
                    <form method="POST" action="{{ route('attendance.agent.mark-uninstalled') }}" class="mt-3 position-relative" style="z-index:1">
                        @csrf
                        <button type="submit" class="btn btn-link btn-sm text-muted p-0"
                                onclick="return confirm('Hide update prompts? Only confirm if you uninstalled the app or do not have it on this PC.');">
                            I uninstalled / app is not installed — hide Update
                        </button>
                    </form>
                    @endunless
                @elseif($upToDate)
                    <a href="{{ $download_url }}" class="btn btn-outline-primary da-download-btn">
                        <i class="ri-download-cloud-2-line" style="font-size:1.2rem"></i>
                        Re-download installer
                    </a>
                    <div class="da-meta">
                        File: {{ $download_filename }} · Same installer upgrades your current app
                    </div>
                @else
                    <a href="{{ $download_url }}" class="btn btn-primary da-download-btn">
                        <i class="ri-download-cloud-2-line" style="font-size:1.2rem"></i>
                        Download for Windows
                    </a>
                    <div class="da-meta">
                        File: {{ $download_filename }} · Safe to install on your company PC
                    </div>
                    <div class="da-meta mt-2">
                        Already installed? <a href="{{ $download_url }}">Download the update</a>
                        and run it over the existing app — no need to quit first.
                    </div>
                @endif
            @else
                <div class="da-unavailable">
                    <i class="ri-information-line me-1"></i>
                    The installer is not on the server yet. Ask IT to upload
                    <strong>{{ $download_filename }}</strong> to the downloads folder, or contact HR for a copy.
                </div>
            @endif

          </div>

            <div class="{{ $macFirst ? 'order-1 mt-3' : 'mt-3' }}">
                @include('attendance.partials.mac-download-actions')
            </div>
        </div>
    </div>

    <div class="da-card mb-4" style="height:auto;border-color:#fecaca;background:linear-gradient(135deg,#fef2f2 0%,#fff 60%)">
        <span class="da-badge" style="color:#b91c1c;background:#fee2e2"><i class="ri-global-line"></i> China edition · v{{ $agent_version }}</span>
        <h3 class="mb-2">Working from China? Download this version</h3>
        <p class="da-step-desc mb-1">
            For computers where the Windows computer name or user name is in Chinese.
            If the app says <strong>Unauthenticated</strong> or <strong>This device is no longer registered</strong>
            right after Google sign-in, install this version.
        </p>
        <p class="da-step-desc mb-3">在中国工作的同事请下载此版本。安装后重新使用 Google 登录即可。</p>
        @if(!empty($china_download_url))
            <a href="{{ $china_download_url }}" class="btn btn-danger da-download-btn" download="5Core-Attendance-Setup-CN.exe">
                <i class="ri-download-cloud-2-line" style="font-size:1.2rem"></i>
                Download China edition
            </a>
            <div class="da-meta">
                File: 5Core-Attendance-Setup-CN.exe · Run it over the existing app (no uninstall needed), then sign in with Google again.
            </div>
        @else
            <div class="da-unavailable">
                <i class="ri-information-line me-1"></i>
                The China edition is not on the server yet. Ask IT to upload
                <strong>5core-attendance-setup-cn.exe</strong> to the downloads folder.
            </div>
        @endif
    </div>

    <div class="da-card da-mac-card mb-4" style="height:auto">
        <span class="da-badge"><i class="ri-apple-fill"></i> Mac · v{{ $agent_version }}</span>
        <h3 class="mb-2">Install on a Mac</h3>
        @if(!empty($mac_downloads))
            <p class="da-step-desc mb-0">
                Use <strong>Download for Mac</strong> above. Open the disk image, drag <strong>5Core Attendance</strong> into Applications, then open it.
                @if(count($mac_downloads) === 1 && ($mac_downloads[0]['arch'] ?? '') === 'universal')
                    This build runs on Apple Silicon (M1–M4) and Intel Macs.
                @else
                    Download the file that matches your chip: Apple Silicon (M1–M4) or Intel.
                @endif
                If macOS says the app is from an unidentified developer, right-click it and choose <strong>Open</strong>.
                Allow Screen Recording and Accessibility when prompted so screenshots and the active app can be recorded while you are clocked in.
            </p>
        @else
            <p class="da-step-desc mb-0">
                A Mac build is not available yet, so there is nothing to install. The message above stays until IT uploads
                <strong>5Core-Attendance-Mac.dmg</strong>.
            </p>
        @endif
    </div>

    @if($needsUpdate)
        @include('partials.attendance-agent-update-modal', [
            'agent_update_available' => true,
            'agent_installed_version' => $agent_installed_version,
            'agent_latest_version' => $agent_latest_version,
            'download_url' => $update_download_url ?? $download_url,
            'agent_platform' => $agent_platform ?? 'windows',
            'agent_mac_download_available' => !empty($mac_downloads),
            'mac_downloads' => $mac_downloads ?? [],
        ])
    @endif

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="da-card">
                <h3><i class="ri-guide-line me-1 text-primary"></i> Setup in 4 steps</h3>
                <ol class="da-steps">
                    <li class="da-step">
                        <span class="da-step-num">1</span>
                        <div>
                            <div class="da-step-title">{{ $needsUpdate ? 'Update (not a second install)' : 'Download &amp; install' }}</div>
                            <p class="da-step-desc">
                                @if($needsUpdate)
                                    Quit the running app from the tray, then click <strong>Update installed app</strong>.
                                    Keep the default install location so Windows replaces the same program — you will not get a second app.
                                @else
                                    On Windows, click <strong>Download for Windows</strong> and run the installer.
                                    If the app is already installed, the same installer updates it in place.
                                    On a Mac, click <strong>Download for Mac</strong>, open the disk image, and drag the app into Applications.
                                @endif
                                You may see a Windows security notice; choose <strong>Run anyway</strong> or ask IT if you are unsure.
                            </p>
                        </div>
                    </li>
                    <li class="da-step">
                        <span class="da-step-num">2</span>
                        <div>
                            <div class="da-step-title">Open the app &amp; sign in</div>
                            <p class="da-step-desc">
                                Open <strong>5Core Attendance</strong> from the Start Menu.
                                When asked for the server URL, enter:
                            </p>
                            <div class="da-url-box">
                                <i class="ri-link"></i>
                                <code>{{ $server_url }}</code>
                            </div>
                            <p class="da-step-desc mt-2 mb-0">
                                Then sign in with Google (same account as the 5Core portal), or use email and password.
                            </p>
                        </div>
                    </li>
                    <li class="da-step">
                        <span class="da-step-num">3</span>
                        <div>
                            <div class="da-step-title">Clock in when you start work</div>
                            <p class="da-step-desc">
                                Press <strong>Clock In</strong> at the beginning of your shift.
                                Minimize the window — the app stays in the system tray (near the clock).
                                Double-click the tray icon anytime to see your time or clock out.
                            </p>
                        </div>
                    </li>
                    <li class="da-step">
                        <span class="da-step-num">4</span>
                        <div>
                            <div class="da-step-title">Use Break &amp; Clock Out</div>
                            <p class="da-step-desc mb-0">
                                Take a break with the <strong>Break</strong> button (lunch, tea, etc.) and
                                <strong>Resume</strong> when you return.
                                Always <strong>Clock Out</strong> at the end of your day.
                            </p>
                        </div>
                    </li>
                </ol>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="da-card mb-3">
                <h3><i class="ri-eye-line me-1 text-primary"></i> What the app records</h3>
                <div class="da-feature">
                    <div class="da-feature-icon green"><i class="ri-time-line"></i></div>
                    <div>
                        <div class="da-feature-title">Work time</div>
                        <p class="da-feature-desc">Active, idle, and break minutes while you are clocked in.</p>
                    </div>
                </div>
                <div class="da-feature">
                    <div class="da-feature-icon blue"><i class="ri-window-line"></i></div>
                    <div>
                        <div class="da-feature-title">Apps you use</div>
                        <p class="da-feature-desc">Which program is in focus (e.g. Excel, Chrome) — not what you type.</p>
                    </div>
                </div>
                <div class="da-feature">
                    <div class="da-feature-icon blue"><i class="ri-speed-up-line"></i></div>
                    <div>
                        <div class="da-feature-title">Connection speed</div>
                        <p class="da-feature-desc">From v1.5.1, a random check every 15 days while working uses about 2.5 MB of test data. Download, upload and latency are shared with Team Monitoring and emailed to the president.</p>
                    </div>
                </div>
                @if($screenshots_enabled)
                <div class="da-feature">
                    <div class="da-feature-icon amber"><i class="ri-screenshot-2-line"></i></div>
                    <div>
                        <div class="da-feature-title">Periodic screenshots</div>
                        <p class="da-feature-desc">Screen captures while clocked in, visible to your manager in Team Monitoring.</p>
                    </div>
                </div>
                @endif
                <div class="da-feature">
                    <div class="da-feature-icon blue"><i class="ri-record-circle-line"></i></div>
                    <div>
                        <div class="da-feature-title">Live screen (when asked)</div>
                        <p class="da-feature-desc">If a manager opens Live from Team Monitoring, your screen streams and is recorded only while their watch window is open.</p>
                    </div>
                </div>
                <div class="da-feature">
                    <div class="da-feature-icon slate"><i class="ri-shield-check-line"></i></div>
                    <div>
                        <div class="da-feature-title">Only while clocked in</div>
                        <p class="da-feature-desc">Hours, apps, and screenshots are tracked only while clocked in. Live view runs only when a manager opens the watch window.</p>
                    </div>
                </div>
            </div>
            <div class="da-note">
                <i class="ri-information-line me-1"></i>
                <strong>Required for remote work.</strong>
                The desktop app must be running and clocked in for your hours to count in Team Monitoring and payroll.
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="da-card">
                <h3><i class="ri-question-line me-1 text-primary"></i> Common questions</h3>
                <div class="da-faq-item">
                    <div class="da-faq-q">Can I close the window?</div>
                    <p class="da-faq-a">Yes. Closing the window only hides it. The app keeps running in the system tray until you Clock Out or quit from the tray menu.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">What if I step away from my desk?</div>
                    <p class="da-faq-a">After a short idle period, the session timer turns red and shows <strong>IDLE</strong> in the app — no popup. Idle time is tracked separately from active work, and the timer returns to normal when you use the computer again.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">Do I need to uninstall before updating?</div>
                    <p class="da-faq-a">No. Quit the app from the tray, then run the new installer and keep the default folder. It updates the same app — it does not create a second copy. Login and settings stay saved.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">Why did I get two apps before?</div>
                    <p class="da-faq-a">That happened if the installer was pointed at a different folder. The update button now installs to the same default location. Remove any extra “5Core Attendance” shortcut if you still see a duplicate, and keep the one whose footer shows v{{ $agent_version }}.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">How do I know I have the latest app?</div>
                    <p class="da-faq-a">Check the footer at the bottom of the app. It must show <strong>v{{ $agent_version }}</strong> (or higher). If it still shows v1.2.x, the update did not install — download again and run the installer.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">How do I install it on a Mac?</div>
                    <p class="da-faq-a">Open the downloaded disk image and drag <strong>5Core Attendance</strong> into Applications. The same file runs on Apple Silicon (M1–M4) and Intel Macs. If macOS says the developer cannot be verified, right-click the app, choose <strong>Open</strong>, then <strong>Open</strong> again. Allow Screen Recording and Accessibility when macOS asks, or app names and screenshots cannot be captured.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">Do I need to keep the browser open?</div>
                    <p class="da-faq-a">No. The desktop app works independently. You only need the browser to download it or view Team Monitoring as a manager.</p>
                </div>
                <div class="da-faq-item">
                    <div class="da-faq-q">Something is not working?</div>
                    <p class="da-faq-a">Try signing out and back in, or restart the app from the Start Menu. If the problem continues, contact IT or HR with a screenshot of the error.</p>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="da-card">
                <h3><i class="ri-computer-line me-1 text-primary"></i> Daily checklist</h3>
                <ul class="list-unstyled mb-0" style="font-size:.82rem;color:#475569">
                    <li class="mb-2"><i class="ri-checkbox-circle-fill text-success me-2"></i>Start your PC and open 5Core Attendance</li>
                    <li class="mb-2"><i class="ri-checkbox-circle-fill text-success me-2"></i>Clock In before starting work</li>
                    <li class="mb-2"><i class="ri-checkbox-circle-fill text-success me-2"></i>Use Break for lunch / short breaks</li>
                    <li class="mb-2"><i class="ri-checkbox-circle-fill text-success me-2"></i>Resume after every break</li>
                    <li class="mb-0"><i class="ri-checkbox-circle-fill text-success me-2"></i>Clock Out when your shift ends</li>
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection

@section('script')
<script>
(function () {
    function setStatus(slot, kind, message) {
        var status = slot.querySelector('[data-mac-status]');
        if (!status) return;
        status.className = 'mac-dl-status' + (kind ? ' ' + kind : '');
        status.textContent = message || '';
    }

    document.querySelectorAll('[data-mac-download]').forEach(function (link) {
        link.addEventListener('click', function (event) {
            if (link.getAttribute('data-confirmed') === '1') {
                link.removeAttribute('data-confirmed');
                var slot = link.closest('.mac-download-slot');
                if (slot) setStatus(slot, 'ok', 'Download started. Open the file when it finishes.');
                return;
            }
            event.preventDefault();
            var slot = link.closest('.mac-download-slot');
            var url = link.getAttribute('href');
            var filename = link.getAttribute('data-filename') || '5Core-Attendance-Mac.dmg';
            link.setAttribute('aria-busy', 'true');
            if (slot) setStatus(slot, 'loading', 'Preparing download…');

            fetch(url, { method: 'HEAD', credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/octet-stream, application/x-apple-diskimage, application/zip' } })
                .then(function (response) {
                    if (response.status === 405 || response.status === 501) {
                        return response;
                    }
                    if (response.status === 404) {
                        throw new Error('The Mac build is not available right now. Contact IT or HR for a copy.');
                    }
                    if (!response.ok) {
                        throw new Error('Download failed (' + response.status + '). Try again or contact IT.');
                    }
                    var type = (response.headers.get('content-type') || '').toLowerCase();
                    if (type.indexOf('text/html') !== -1) {
                        throw new Error('The server returned a page instead of the Mac app. Contact IT.');
                    }
                    var length = parseInt(response.headers.get('content-length') || '0', 10);
                    if (length > 0 && length < 1024 * 1024) {
                        throw new Error('The Mac file on the server looks incomplete. Contact IT.');
                    }
                    return response;
                })
                .then(function () {
                    link.setAttribute('data-confirmed', '1');
                    link.setAttribute('aria-busy', 'false');
                    if (slot) setStatus(slot, 'ok', 'Download started for ' + filename + '.');
                    link.click();
                })
                .catch(function (error) {
                    link.setAttribute('aria-busy', 'false');
                    if (slot) setStatus(slot, 'err', (error && error.message) ? error.message : 'Download failed.');
                });
        });
    });
})();
</script>
@endsection
