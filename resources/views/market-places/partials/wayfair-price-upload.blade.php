<div id="wf-upload-alert" class="alert alert-warning py-1 px-2 small mb-1" style="display:none;"></div>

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
