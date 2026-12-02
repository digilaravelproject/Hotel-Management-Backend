# Local & Hotel-LAN Videos Grid Design

**Date:** 2026-12-02  
**Status:** Approved for Implementation  
**Scope:**
1. Revert Home Screen background video in `tv_template_v2.0.1`
2. DishTV APK (`Hotel_TV_App - Dish_Tv`): Local `/sdcard/HotelVideos/` + Hotel LAN Video Server scanner & HTTP `206` Range streaming
3. TV Template (`tv_template_v2.0.1`): `hotel_menu` -> **Videos** 3-column thumbnail grid + 16:9 D-Pad video player

---

## 1. Revert Home Screen
- Remove `<video id="bg-video-player">`, `<div id="bg-youtube-player">`, `hls.min.js`, and `videoCache.js` from `index.html` and `app.js`.
- Home Screen returns to lightweight `cover_image` / `slider_images` only (zero idle CPU/RAM drain).

---

## 2. Dual-Source Video Discovery (Local Box + Hotel LAN Server)
1. **Local Box Folder:** `/sdcard/HotelVideos/` (auto-created if missing). Supports `.mp4`, `.mkv`, `.webm`, `.mov`, `.avi`, `.m4v`.
2. **Hotel LAN Server (Big Hotel Topology):**
   - Optional LAN Server URL stored on TV (e.g. `http://192.168.1.50:8080/videos/`).
   - `getLocalVideos()` in `flutter_bridge_handler.dart` checks if a LAN URL is configured:
     - Fetches `videos.json` (array of `{ name, url }`) OR parses standard Apache/Nginx HTML directory listing for video links (`.mp4`, `.mkv`, etc.).
     - If LAN URL is not set or unreachable, automatically falls back to `/sdcard/HotelVideos/`.
3. **HTTP `206 Partial Content` Range Support (`local_template_server.dart`):**
   - `/local-video?file=<name>` streams local files with `Accept-Ranges: bytes` and `206 Partial Content` so `<video>` seeks/plays with zero lag via hardware `media.codec`.

---

## 3. TV Template UI (`tv_template_v2.0.1`)
- **Menu Entry:** Add `videos` item inside `hotel_menu` (*Videos*).
- **3-Column Grid:** Displays 3 video cards per row with auto-captured `<video>` frame thumbnails (`#t=2.0`) + clean title.
- **16:9 Player Modal:** Opens on `OK/ENTER` (no autoplay on grid; plays when selected).
  - `OK/ENTER`: Play / Pause toggle
  - `LEFT / RIGHT / UP / DOWN`: Navigate 3-column grid
  - `BACK`: Close player -> return to grid -> return to menu
