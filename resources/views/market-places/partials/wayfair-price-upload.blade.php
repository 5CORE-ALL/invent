<div class="mb-2" id="wayfair-price-upload-panel" title="Wayfair price upload">
    <div id="wf-upload-toolbar">
        <span class="badge bg-secondary" id="wf-upload-queue-badge">Queue: checking</span>
        <span class="badge bg-secondary" id="wf-upload-worker-badge">Wayfair Upload Worker: checking</span>
        <span class="badge bg-light text-dark border" title="Automatic upload">Auto <span id="wf-upload-enabled">—</span></span>
        <span class="badge bg-light text-dark border" title="Schedule">Sched <span id="wf-upload-schedule">—</span></span>
        <span class="badge bg-light text-dark border" title="Last upload">Last <span id="wf-upload-last">—</span></span>
        <span class="badge bg-light text-dark border" title="Last status">Status <span id="wf-upload-status">—</span></span>
        <span class="badge bg-light text-dark border" title="Last file">File <span id="wf-upload-file">—</span></span>
        <span class="badge bg-light text-dark border" title="SKUs in file">SKUs <span id="wf-upload-skus">—</span></span>
        <span class="badge bg-light text-dark border" title="Changed SKUs">Changed <span id="wf-upload-changed">—</span></span>
        <span class="badge bg-light text-dark border" title="Successful">OK <span id="wf-upload-ok">—</span></span>
        <span class="badge bg-light text-dark border" title="Failed">Fail <span id="wf-upload-bad">—</span></span>
        <span class="badge bg-light text-dark border" title="Attempts">Try <span id="wf-upload-attempts">—</span></span>
        <span class="badge bg-light text-dark border" title="Wayfair reference">Ref <span id="wf-upload-ref">—</span></span>
        <span class="badge bg-light text-dark border" title="Last job started">Start <span id="wf-upload-job-started">—</span></span>
        <span class="badge bg-light text-dark border" title="Last job completed">Done <span id="wf-upload-job-completed">—</span></span>
        <span class="badge bg-light text-dark border" title="Last job failed">Job fail <span id="wf-upload-job-failed">—</span></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="wf-upload-generate" title="Generate File" aria-label="Generate File"><i class="fas fa-file"></i></button>
        <button type="button" class="btn btn-sm btn-primary" id="wf-upload-now" title="Upload Now" aria-label="Upload Now"><i class="fas fa-upload"></i></button>
        <button type="button" class="btn btn-sm btn-warning" id="wf-upload-retry" title="Retry Failed" aria-label="Retry Failed"><i class="fas fa-rotate-right"></i></button>
        <button type="button" class="btn btn-sm btn-outline-dark" id="wf-upload-history-btn" data-bs-toggle="modal" data-bs-target="#wfUploadHistoryModal" title="View History" aria-label="View History"><i class="fas fa-clock-rotate-left"></i></button>
    </div>
    <div id="wf-upload-alert" class="alert alert-warning py-1 px-2 small mb-0 mt-1" style="display:none;"></div>
</div>

<div class="modal fade" id="wfUploadHistoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Wayfair upload history</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle" id="wf-upload-history-table">
                        <thead>
                            <tr>
                                <th>Date/Time</th>
                                <th>File</th>
                                <th>Total SKUs</th>
                                <th>Changed SKUs</th>
                                <th>Status</th>
                                <th>Attempts</th>
                                <th>Wayfair Reference</th>
                                <th>Error</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="wfUploadErrorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Upload error</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body"><pre id="wf-upload-error-text" class="mb-0 small" style="white-space:pre-wrap;"></pre></div>
        </div>
    </div>
</div>
