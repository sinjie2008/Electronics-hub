import assert from 'node:assert/strict';
import { test } from 'node:test';
import { MediaApi } from '../Modules/Catalog/resources/assets/js/media_api.js';

globalThis.location = new URL('https://hub.test/admin/catalog/media-library');

test('shows the registered image in place of the file icon after it loads', () => {
    const previewUrl = '/catalog/api/media/preview.php?id=123';
    const image = new EventTarget();
    globalThis.document = { createElement: (tag) => Object.assign(image, { tag }) };
    const card = {
        children: ['IMG'],
        append(child) { this.children.push(child); },
        replaceChildren(child) { this.children = [child]; },
    };

    MediaApi.showThumbnail(card, { mimeType: 'image/png', previewUrl, sizeBytes: 3000000 });
    image.dispatchEvent(new Event('load'));

    assert.equal(image.tag, 'img');
    assert.equal(image.src, 'https://hub.test/catalog/api/media/preview.php?id=123');
    assert.deepEqual(card.children, [image]);
});

test('leaves file icons in place for missing or unsupported previews', () => {
    const card = { append() { assert.fail('Unexpected thumbnail'); } };

    MediaApi.showThumbnail(card, { mimeType: 'image/png', previewUrl: null });
    MediaApi.showThumbnail(card, { mimeType: 'image/svg+xml', previewUrl: '/vector' });
    MediaApi.showThumbnail(card, { mimeType: 'application/pdf', previewUrl: '/datasheet' });
});

test('refuses external, credentialed and non-HTTP preview addresses', () => {
    for (const url of ['//example.test/image', 'https://user@hub.test/file', 'blob:https://hub.test/id', 'data:image/png,abc']) {
        assert.throws(() => MediaApi.sameOriginUrl(url), /not allowed/);
    }
});
