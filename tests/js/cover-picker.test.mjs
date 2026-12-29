import test from 'node:test';
import assert from 'node:assert/strict';
import { coverPicker } from '../../resources/js/cover-picker.js';

function picker(existingUrl = '') {
    const component = coverPicker(existingUrl);
    component.$refs = { input: { value: 'selected' } };
    return component;
}

test('selecting a supported image shows its immediate preview and filename', () => {
    const component = picker('/storage/current.jpg');
    const image = new File([new Uint8Array([1, 2, 3])], 'new-cover.webp', { type: 'image/webp' });
    component.choose(image);

    assert.match(component.previewUrl, /^blob:/);
    assert.equal(component.filename, 'new-cover.webp');
    assert.equal(component.imageUrl, component.previewUrl);
    assert.equal(component.imageName, 'new-cover.webp');
});

test('invalid files clear the selection and preserve the existing cover preview', () => {
    const component = picker('/storage/current.jpg');
    component.choose(new File(['x'], 'bad.svg', { type: 'image/svg+xml' }));

    assert.match(component.error, /JPG, JPEG, PNG ou WEBP/);
    assert.equal(component.previewUrl, '');
    assert.equal(component.imageUrl, '/storage/current.jpg');
    assert.equal(component.$refs.input.value, '');
});

test('clearing a new selection keeps the saved image intact', () => {
    const component = picker('/storage/current.jpg');
    component.choose(new File(['x'], 'new.png', { type: 'image/png' }));
    component.clear();

    assert.equal(component.imageUrl, '/storage/current.jpg');
    assert.equal(component.filename, '');
});
