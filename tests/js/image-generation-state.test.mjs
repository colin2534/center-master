import assert from 'node:assert/strict';
import { isImageGenerationLocked } from '../../resources/js/user/lib/image-generation-state.mjs';

assert.equal(isImageGenerationLocked({ imageLoading: true, imageTaskStatus: '' }), true);
assert.equal(isImageGenerationLocked({ imageLoading: false, imageTaskStatus: 'processing' }), true);
assert.equal(isImageGenerationLocked({ imageLoading: false, imageTaskStatus: 'uncertain' }), false);
assert.equal(isImageGenerationLocked({ imageLoading: false, imageTaskStatus: 'failed' }), false);

console.log('image generation state tests passed');
