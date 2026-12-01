# Hotel Background Video Streaming & Caching Design

**Date:** 2026-12-01  
**Status:** Pending Approval  
**Scope:** Video Compression (`ffmpeg`), Laravel Backend (`Hotel-Management-Backend`), TV Template (`tv_template_v2.0.1`)  
**Constraint:** Zero changes to Flutter TV APK (`Hotel_TV_App - Dish_Tv`)

---

## 1. Goal & Why
Play the 15m 45s (~603 MB) property showcase video smoothly as a continuous background on the TV home screen—just like a live TV channel—without hanging low-RAM Android TVs (e.g., DishTV `DV-905XSTV HTL`, Android 12):
- **Play-while-downloading:** Start playback within ~1–2 seconds without waiting for the full file to download.
- **Persistent chunk cache:** Save downloaded segments on the device so subsequent boots/loops play from local cache.
- **Instant fallback:** Show `cover_image` / `slider_images` immediately until video frames are ready, or whenever offline/slow.
- **Multi-hotel support:** Allow any hotel in Hotel Admin to upload/link or delete their background video, with automatic cache cleanup on the TV when the video changes or is removed.

---

## 2. Constraints Discovered in Existing System
1. **Flutter App Auto-Cacher Trap (`TemplateManagerService._isCacheableUrl`):**  
   The unmodified APK scans every URL in `data.json` and treats any URL containing `/uploads/`, `/storage/`, or image extensions as an image to download at startup with a 15-second `receiveTimeout`. Therefore, video URLs **must** live under `/tv-media/` (never `/uploads/` or `/storage/`).
2. **Cross-Origin (`127.0.0.1` → `app.paxtvlauncher.com`):**  
   The APK serves `index.html` from `http://127.0.0.1:40441`. Fetching HLS segments from the server via `hls.js` + `CacheStorage` requires `Access-Control-Allow-Origin: *` on `/tv-media/` in `public/.htaccess`.
3. **GoDaddy cPanel Shared Hosting:**  
   Cannot run `ffmpeg` transcoding or 600 MB PHP uploads on the server. Video compression and HLS chunking must be done locally before upload.
4. **Screensaver (`checkMediaActiveScript`):**  
   The APK checks `document.querySelector('video:not([paused])')`. Toggling/managing the `paused` attribute on `<video>` controls whether the screensaver activates when idle.

---

## 3. Chosen Approach: HLS (`.m3u8` + 4s `.ts` chunks) + `CacheStorage`
- **Local Compression (`ffmpeg`):**  
  Convert `W PROPERTY VIDEO 2026 (1).mp4` (1080p30, H.264 High@L5.0, 5.0 Mbps, 603 MB) → **1080p30, H.264 High@Level 4.0, CRF 24–25, ~150–180 MB**, segmented into **4-second `.ts` chunks** (~1 MB each) + `master.m3u8` playlist.
- **Why HLS + `CacheStorage`:**  
  - Low-RAM TVs only buffer ~2–3 MB in RAM at a time (zero OOM crashes).
  - `hls.js` custom loader checks `CacheStorage` (`hotel-video-cache-v1`) per `.ts` chunk: if cached, serves from disk; if not, fetches from network, plays immediately, and writes to `CacheStorage` in the background.
  - When `background_video` URL changes or becomes `null`, the theme purges old cached chunks automatically.

---

## 4. Architecture & Changes

### A. Backend (`Hotel-Management-Backend`)
1. **Database & Model:**  
   - Add `background_video` (nullable string) to `hotel_admins` table and `$fillable` in `app/Models/HotelAdmin.php`.
   - Expose `hotel.media.background_video` (full URL or `null`) in `app/Http/Resources/TvLoginResource.php`.
2. **Hotel Admin UI & Controller:**  
   - Update `resources/views/hotel_admin/hotel_info.blade.php` with a **Background Video** card:
     - Option to upload a pre-compressed `.mp4` or HLS `.zip` (extracted to `public/tv-media/hotel_{id}/`) OR paste an external `.m3u8`/`.mp4` URL.
     - **Delete Video** button to remove files and set `background_video = null` (which triggers `TvConfigObserver` to sync `data.json` to TVs).
   - Update `app/Http/Controllers/HotelAdmin/ProfileController.php` to handle upload/extract/URL save/delete cleanly.
3. **CORS (`public/.htaccess`):**  
   - Add `Access-Control-Allow-Origin: *` and `Cache-Control` headers for `/tv-media/` files.

### B. TV Template (`tv_template_v2.0.1`)
1. **HTML (`index.html`):**  
   - Layer `<video id="bg-video-player" muted playsinline loop>` above the existing `sliderImages` / `cover_image` container, starting at `opacity-0` and fading to `opacity-100` only on `playing`/`canplay`.
2. **JS (`assets/js/hls.min.js` + `assets/js/videoCache.js` + `assets/js/app.js`):**  
   - Initialize `hls.js` with a `CacheStorage`-backed loader when `hotel.media.background_video` is present.
   - If `background_video` changes or is `null`, purge mismatched `CacheStorage` entries.
   - Pause & hide `<video>` when `currentView !== 'home'` to free GPU/RAM for sub-screens, and resume when returning home.
   - On network error/stall, keep `cover_image` / `slider_images` visible and retry silently in the background.

### C. Future APK Note (Not in Current Scope)
Currently, `CacheStorage` lives inside WebView storage, which is cleared if the APK runs `clearCache()` / `clearLocalStorage()` during a full template ZIP update. In a future APK update, adding HTTP `206 Partial Content` to `local_template_server.dart` and chunked video caching to `template_manager_service.dart` will persist video in `cached_media/` across template updates.
