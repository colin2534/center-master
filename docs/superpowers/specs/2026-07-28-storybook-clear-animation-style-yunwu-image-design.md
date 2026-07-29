# Animation Storybook Clear Animation Style And Yunwu Image Design

## Goal

Update only the animation storybook workflow so new work starts with a clearer, more eye-catching children's animation IP style and sends image generation through the Yunwu GPT Image 2 route.

## Visual Default

The animation storybook default becomes a clear, commercial children's animation IP look:

- The character is the first visual focus and occupies about 50%-65% of the frame height.
- The silhouette is simple, rounded, clean, and immediately readable on a phone screen.
- Eyes, mouth shapes, expressions, and poses are larger and more expressive.
- Character materials follow the actual asset: fur, skin, fabric, feathers, or a smooth cartoon surface may all be used. Plush fur is optional, not mandatory.
- Backgrounds retain required story facts and spatial layers, but use less detail and contrast than the character.
- Natural shadow, edge light, and color separation integrate the character into the scene without making it look isolated.
- The result may use polished 2.5D or 3D animation rendering, but must avoid cheap plastic surfaces, excessive photorealism, and texture noise.
- Text, logos, watermarks, garbled text, excessive blur, and visually busy backgrounds remain prohibited.

The static storybook portrait style is outside this change and remains unchanged.

## Draft Compatibility

- New animation storybook drafts use the new style.
- Empty style values and the two former system default style values migrate to the new style when a draft loads.
- User-written custom style anchors remain untouched.
- Existing scripts, shots, generated images, videos, and asset edits remain untouched.

## Image Routing

- The animation storybook image model defaults to `gpt-image-2`.
- The animation storybook image quality defaults to `auto`, which is the verified compatible setting for this route.
- Existing drafts saved with the former default `gpt-image-2-official` migrate to `gpt-image-2`.
- Backend image routing selects an enabled image integration matching the requested model before falling back to the category default.
- Therefore `gpt-image-2` and its `gpt-image-2-c` fallback remain on the Yunwu integration. They do not silently cross over to ToAPIs.
- `gpt-image-2-official` continues to use the ToAPIs integration when explicitly selected elsewhere.
- Image generation keeps the overall request timeout but does not abort merely because the upstream sends no response bytes for 30 seconds; generation APIs commonly remain silent until the image is complete.

## Verification

- JavaScript tests cover default style/model selection, legacy migration, and custom-style preservation.
- Laravel feature tests cover model-specific image integration routing.
- Run the focused tests, frontend type checking, and production build.
