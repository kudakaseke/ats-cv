(() => {
    const context = document.modelContext ?? navigator.modelContext;
    if (typeof context?.registerTool !== 'function') return;

    const { name, description, guide } = document.currentScript.dataset;

    async function registerGuide() {
        try {
            await context.registerTool({
                name,
                description,
                inputSchema: { type: 'object', properties: {}, additionalProperties: false },
                async execute(_input, { signal } = {}) {
                    const response = await fetch(guide, {
                        credentials: 'omit',
                        headers: { Accept: 'text/markdown' },
                        signal,
                    });
                    if (!response.ok || !response.headers.get('content-type')?.startsWith('text/markdown')) {
                        throw new Error('The public ATS CV Detector guide is unavailable.');
                    }

                    return { content: [{ type: 'text', text: await response.text() }] };
                },
            });
        } catch (error) {
            console.warn('WebMCP guide registration failed.', error);
        }
    }

    void registerGuide();
})();
