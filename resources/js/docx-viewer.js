import { renderAsync } from 'docx-preview';

const viewer = document.getElementById('docx-viewer');
const status = document.getElementById('docx-status');

async function show() {
    const response = await fetch(viewer.dataset.url, { credentials: 'same-origin' });

    if (! response.ok) {
        throw new Error(`Could not load the document (${response.status})`);
    }

    await renderAsync(await response.blob(), viewer, null, {
        renderAltChunks: false, // these can carry raw HTML
        useBase64URL: true,
    });

    viewer.querySelectorAll('a[href]').forEach((link) => {
        const href = link.getAttribute('href');

        if (href.startsWith('#')) {
            return;
        }

        if (/^(https?:|mailto:|tel:)/i.test(href)) {
            link.target = '_blank';
            link.rel = 'noopener noreferrer';
        } else {
            link.removeAttribute('href');
        }
    });

    fit();
    status.remove();
}

/** Shrink pages that are wider than the window, e.g. on a phone. */
function fit() {
    const page = viewer.querySelector('section.docx');

    if (page) {
        viewer.style.zoom = 1;
        viewer.style.zoom = Math.min(1, document.documentElement.clientWidth / (page.offsetWidth + 24));
    }
}

window.addEventListener('resize', fit);

show().catch((error) => {
    console.error(error);
    status.textContent = 'This document could not be displayed. Please download it instead.';
});
