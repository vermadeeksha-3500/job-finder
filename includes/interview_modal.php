<?php
/**
 * Reusable Interview Scheduling Modal Partial
 * Employer applications.php aur view-candidate.php dono par use hota hai.
 * Expects optional $interviewModalActionUrl variable.
 */
$modalAction = $interviewModalActionUrl ?? (BASE_URL . '/employer/applications.php');
?>
<div class="modal fade" id="scheduleInterviewModal" tabindex="-1" aria-labelledby="scheduleInterviewModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <form method="POST" action="<?= e($modalAction); ?>">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()); ?>">
                <input type="hidden" name="action" value="schedule_interview">
                <input type="hidden" name="application_id" id="interviewAppId" value="0">
                <?php if (!empty($returnQuery ?? '')): ?>
                    <input type="hidden" name="return_query" value="<?= e((string) $returnQuery); ?>">
                <?php endif; ?>

                <div class="modal-header border-bottom-0">
                    <div>
                        <h2 class="modal-title h5 fw-bold" id="scheduleInterviewModalLabel">Schedule Interview</h2>
                        <p class="small text-secondary mb-0" id="interviewCandidateLabel"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body pt-0">
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label for="interviewDate" class="form-label small fw-semibold">Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="interviewDate" name="interview_date" min="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-6">
                            <label for="interviewTime" class="form-label small fw-semibold">Time <span class="text-danger">*</span></label>
                            <input type="time" class="form-control" id="interviewTime" name="interview_time" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="interviewMode" class="form-label small fw-semibold">Interview Mode <span class="text-danger">*</span></label>
                        <select class="form-select" id="interviewMode" name="mode" required>
                            <option value="online">Online (Video Call)</option>
                            <option value="in-person">In-Person (Office Visit)</option>
                            <option value="phone">Phone Call</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="interviewLink" class="form-label small fw-semibold">
                            Meeting Link / Venue / Contact
                        </label>
                        <input type="text"
                               class="form-control"
                               id="interviewLink"
                               name="meeting_link"
                               maxlength="255"
                               placeholder="https://meet.google.com/... or Office Address">
                    </div>

                    <div>
                        <label for="interviewNotes" class="form-label small fw-semibold">Instructions / Notes <span class="text-muted fw-normal">(Optional)</span></label>
                        <textarea class="form-control"
                                  id="interviewNotes"
                                  name="notes"
                                  rows="3"
                                  maxlength="1500"
                                  placeholder="Topics to prepare, interviewer name, or documents to carry..."></textarea>
                    </div>
                </div>

                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary fw-semibold">
                        <i class="bi bi-calendar-check me-1"></i> Save &amp; Notify Candidate
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const appIdInput = document.getElementById('interviewAppId');
    const candidateLabel = document.getElementById('interviewCandidateLabel');
    const dateInput = document.getElementById('interviewDate');
    const timeInput = document.getElementById('interviewTime');
    const modeSelect = document.getElementById('interviewMode');
    const linkInput = document.getElementById('interviewLink');
    const notesInput = document.getElementById('interviewNotes');

    document.querySelectorAll('.schedule-interview-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (appIdInput) appIdInput.value = btn.dataset.appId || '0';
            if (candidateLabel) candidateLabel.textContent = btn.dataset.candidate || '';
            if (dateInput) dateInput.value = btn.dataset.date || '';
            if (timeInput) timeInput.value = (btn.dataset.time || '').slice(0, 5);
            if (modeSelect) modeSelect.value = btn.dataset.mode || 'online';
            if (linkInput) linkInput.value = btn.dataset.link || '';
            if (notesInput) notesInput.value = btn.dataset.notes || '';
        });
    });
});
</script>
