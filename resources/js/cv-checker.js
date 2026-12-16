window.cvChecker = (boot) => ({
    step: 1, industry: '', job: '', resumeText: '', filename: '', busy: false, error: '', result: null,
    modalOpen: false, aiDraft: null, originalScore: null, dragging: false,
    reviewPromptOpen: false,
    credits: boot.credits ?? 0, operations: {}, confirmedKeywords: [],
    csrf: boot.csrf, draftOperation: null,
    processing: '', progress: 0, progressTimer: null,
    progressSteps() {
        return this.processing === 'fix'
            ? ['Reviewing your CV and job requirements', 'Tailoring your experience', 'Highlighting skills and competencies', 'Preparing your fixed CV']
            : ['Parsing your resume', 'Analyzing your experience', 'Extracting your skills', 'Generating recommendations'];
    },
    startProgress(mode) {
        this.stopProgress();
        this.processing = mode; this.progress = 0;
        if (!this.$refs.scanDialog.open) this.$refs.scanDialog.showModal();
        this.modalOpen = true;
        this.progressTimer = setInterval(() => {
            // Estimated waiting progress: only a successful API response completes it.
            this.progress = Math.min(94, this.progress + Math.max(0.2, (94 - this.progress) * 0.045));
        }, 700);
    },
    stopProgress() { clearInterval(this.progressTimer); this.progressTimer = null; },
    destroy() { this.stopProgress(); },
    matchLevel() {
        const score = this.result?.keyword_score ?? 0;
        return score >= 80 ? 'High requirements match' : score >= 50 ? 'Moderate requirements match' : 'Low requirements match';
    },
    operation(feature) {
        const fingerprint = JSON.stringify([this.industry, this.job, this.resumeText, feature === 'revamp' ? this.confirmedKeywords : []]);
        if (this.operations[feature]?.fingerprint !== fingerprint) {
            // randomUUID requires HTTPS; getRandomValues also works on local-network HTTP previews.
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 0x0f) | 0x40;
            bytes[8] = (bytes[8] & 0x3f) | 0x80;
            const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
            const id = `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
            this.operations[feature] = {fingerprint, id};
        }
        return this.operations[feature].id;
    },
    nextJob() {
        if (!this.job.trim()) { this.error = 'Paste the job description first.'; return; }
        this.error = ''; this.result = null; this.originalScore = null; this.modalOpen = false; this.confirmedKeywords = []; this.step = 2;
    },
    nextResume() {
        if (!this.resumeText.trim()) { this.error = 'Upload your resume first.'; return; }
        this.error = ''; this.step = 3;
    },
    async request(url, options) {
        const send = () => fetch(url, { ...options, redirect: 'manual', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf, ...(options.headers || {}) } });
        const sessionMessage = 'Sign in to the same account in another tab, then retry here. Keep this tab open to preserve your CV.';
        let response = await send();
        if (response.status === 419 && boot.sessionUrl) {
            const session = await fetch(boot.sessionUrl, { cache: 'no-store', redirect: 'manual', headers: { Accept: 'application/json' } });
            const current = session.ok ? await session.json().catch(() => null) : null;
            if (current?.user_id !== boot.userId || typeof current?.csrf !== 'string' || !current.csrf) {
                throw new Error(sessionMessage);
            }
            this.csrf = current.csrf;
            response = await send();
        }
        let parsed = true;
        const decoded = await response.json().catch(() => { parsed = false; return null; });
        const validBody = parsed && decoded !== null && typeof decoded === 'object' && !Array.isArray(decoded);
        const body = validBody ? decoded : {};
        if (Number.isInteger(body.credits_remaining)) {
            this.credits = body.credits_remaining;
            window.dispatchEvent(new CustomEvent('credits-updated'));
        }
        if (response.status === 401 || response.status === 419 || response.type === 'opaqueredirect') throw new Error(sessionMessage);
        if (response.status === 429) throw new Error('Too many requests. Please wait a moment before trying again.');
        if (!response.ok) {
            // A proxy failure may hide a completed, charged operation. Preserve its ID
            // unless our API confirms that this exact request failed and can be retried anew.
            if (response.status === 503 && body.operation_failed === true && typeof options.body === 'string') {
                let requestId;
                try { requestId = JSON.parse(options.body).operation_id; } catch { /* Uploads have no operation ID. */ }
                if (requestId && body.operation_id === requestId) {
                    for (const [feature, operation] of Object.entries(this.operations)) {
                        if (operation.id === requestId) delete this.operations[feature];
                    }
                }
            }
            const message = Object.values(body.errors || {}).flat()[0] || body.message || 'Something went wrong. Please try again.';
            const reference = body.reference || response.headers.get('X-Error-Reference');
            throw new Error(message + (/^[0-9a-f-]{36}$/i.test(reference || '') ? ` (Reference: ${reference})` : ''));
        }
        if (!validBody || !response.headers.get('Content-Type')?.includes('application/json')) throw new Error('The server returned an unexpected response. Please reload and try again.');
        return body;
    },
    async upload(file) {
        if (!file || this.busy) return;
        if (!/\.(pdf|docx|txt)$/i.test(file.name) || file.size > 5 * 1024 * 1024) { this.error = 'Choose a PDF, DOCX or TXT file up to 5 MB.'; return; }
        this.busy = true; this.error = '';
        try {
            const form = new FormData(); form.append('file', file);
            const data = await this.request(boot.uploadUrl, { method: 'POST', body: form });
            this.resumeText = data.text; this.filename = file.name; this.result = null; this.confirmedKeywords = [];
        } catch (error) { this.error = error.message; }
        finally { this.busy = false; }
    },
    async detect() {
        if (this.busy) return;
        if (!this.resumeText.trim()) { this.error = 'Upload your CV first.'; return; }
        this.busy = true; this.error = ''; this.result = null;
        try {
            this.result = await this.request(boot.detectUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ resume_text: this.resumeText }) });
            this.$nextTick(() => this.$refs.detectResults.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        } catch (error) { this.error = error.message; }
        finally { this.busy = false; }
    },
    async scan() {
        if (this.busy) return;
        const text = this.resumeText;
        if (!text.trim()) { this.error = 'Your resume cannot be empty.'; return; }
        this.result = null; this.step = 3;
        this.busy = true; this.error = '';
        this.startProgress('scan');
        try {
            const result = await this.request(boot.scanUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ industry: this.industry, job_description: this.job, resume_text: text, operation_id: this.operation('analyse') }) });
            if (!Array.isArray(result.matched) || !Array.isArray(result.missing) || !Number.isFinite(result.keyword_score) || !Number.isFinite(result.total)) {
                throw new Error('The server returned an unexpected response. Please retry your existing request.');
            }
            delete this.operations.analyse;
            this.progress = 100;
            this.resumeText = text; this.result = result; this.confirmedKeywords = [];
            if (this.originalScore === null) this.originalScore = result.keyword_score;
            this.step = 4;
            this.$nextTick(() => {
                this.$refs.scanDialog.showModal(); this.modalOpen = true;
                if (result.review_prompt_due) {
                    this.$refs.reviewDialog.showModal(); this.reviewPromptOpen = true;
                }
            });
        } catch (error) { this.error = error.message; }
        finally { this.stopProgress(); this.processing = ''; this.busy = false; }
    },
    closeResults() { if (!this.busy) this.$refs.scanDialog.close(); },
    closeReviewPrompt() { if (this.$refs.reviewDialog?.open) this.$refs.reviewDialog.close(); },
    async openEditor(form) {
        const data = new FormData(form);
        data.delete('_token');
        const response = await this.request(form.getAttribute('action'), { method: 'POST', body: data });
        if (response.redirect !== boot.editorUrl) throw new Error('The editor could not be opened. Please retry.');
        window.location.assign(boot.editorUrl);
    },
    async reviewCv(form) {
        if (this.busy) return;
        this.busy = true; this.error = '';
        try { await this.openEditor(form); }
        catch (error) { this.error = error.message; }
        finally { this.busy = false; }
    },
    async fix() {
        if (this.busy) return;
        if (!this.$refs.scanDialog.open) { this.$refs.scanDialog.showModal(); this.modalOpen = true; }
        this.busy = true; this.error = '';
        this.startProgress('fix');
        try {
            const operationId = this.operation('revamp');
            if (this.draftOperation !== operationId) {
                const draft = await this.request(boot.rewriteUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ industry: this.industry, job_description: this.job, resume_text: this.resumeText, confirmed_keywords: this.confirmedKeywords, operation_id: operationId }) });
                if (typeof draft.rewritten_resume !== 'string' || !draft.rewritten_resume.trim()) {
                    throw new Error('The server returned an unexpected response. Please retry your existing request.');
                }
                this.aiDraft = draft;
                this.draftOperation = operationId;
            }
            this.stopProgress(); this.progress = 100;
            await this.$nextTick();
            await this.openEditor(this.$refs.generatedForm);
        } catch (error) { this.stopProgress(); this.processing = ''; this.error = error.message; this.busy = false; }
    },
});
