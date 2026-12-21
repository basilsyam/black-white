# F01.1 hero video

Header/hero correction: the home header now uses sticky document flow and opaque theme surfaces. The hero height is capped by the viewport minus the measured header and contains the entire selected video frame. The poster is hidden once the single video plays. A ResizeObserver updates the header-height variable; the chosen video remains stable during resize. Sampled one frame at 4 seconds from each source: the blurred scenery is part of the supplied footage; that sampled frame did not show a distinct added solid black border. This is not a complete inspection of every frame or a finding about all encoded artifacts. `npm run build` and the existing PWA test passed. The local `http://127.0.0.1:8000/?lang=en` request timed out after 8 seconds, so desktop/mobile screenshots, network-panel verification and actual viewport/theme/language matrix remain blocked and must not be represented as passed.

The existing hero now uses the supplied bw-* video and poster assets. Initial selection uses portrait/mobile up to 599 CSS px, other portrait/tablet, landscape at least 2:1/ultrawide, otherwise desktop. One video is attached; VP9 WebM is preferred when supported, with H.264 MP4 fallback on unsupported format or playback error. Source remains fixed across resize to prevent repeated transfers. Posters use corresponding responsive sources. Videos and posters use contain, preserving full frame with a black background where aspect ratios differ. The muted looping video pauses while hidden/offscreen, respects reduced motion and data saving, and exposes a pause/play control. Motion or connection preferences can be overridden by deliberate play.

FFmpeg 4.1 inspection: all clips are 8.00 s, 30 fps, no audio, H.264 MP4 and VP9 WebM, yuv420p.

| Variant | Dimensions | MP4 bytes / kbps | WebM bytes / kbps | WebP bytes |
| --- | --- | --- | --- | --- |
| desktop | 1920×1080 | 1,405,356 / 1401 | 958,555 / 958 | 57,602 |
| mobile | 1080×1920 | 1,891,588 / 1887 | 1,332,454 / 1332 | 70,472 |
| tablet | 1536×2048 | 2,316,894 / 2313 | 1,510,449 / 1510 | 80,784 |
| ultrawide | 2560×1080 | 1,743,916 / 1740 | 1,143,157 / 1143 | 72,928 |

All expected assets present. Originals were not transcoded or overwritten. Visual inspection of full footage, codec integrity beyond metadata, MP4 fast-start, byte-range behavior and poster alignment remains outstanding.

Changed resources/views/components/f01-hero.blade.php, resources/js/f01-hero.js and resources/css/app.css. No SEO/PWA or backend changes. JS syntax check, npm run build, and node --test tests/pwa-cache.test.cjs passed. Browser/device compatibility, source waterfall, 11 viewport screenshots, iOS/Safari, LCP/CLS/INP, transferred bytes, CPU and dropped-frame comparisons have not been measured. The prior placeholder footage is unavailable in the current directory, so a valid before/after comparison was not collected.
