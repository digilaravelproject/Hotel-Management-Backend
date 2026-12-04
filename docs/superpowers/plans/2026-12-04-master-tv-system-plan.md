# Master Implementation Plan: TV Theme UI, Dynamic Menus, Flights/Weather, Promo Channels & ExoPlayer Banner

**Date:** 2026-12-04  
**Status:** Ready for Approval  
**Repositories:**
1. `Hotel-Management-Backend` (Laravel 11)
2. `tv_template_v2.0.1` (TV WebView Theme)
3. `Hotel_TV_App - Dish_Tv` (Flutter + Kotlin Android TV APK)

---

## Phase 1: Backend (`Hotel-Management-Backend`)

### 1.1 Dynamic Menu Name & Icon (Super Admin + Hotel Admin)
- **Super Admin (`super_admin/menus/default.blade.php` + `MenuController`):**
  - Allow editing **Menu Name** and **uploading custom Icon** (`.png`/`.webp`/`.svg` saved to `public/images/menu_icons/`) globally for every default menu item (e.g., `Hotel Info`).
- **Hotel Admin (`hotel_admin/devices/menus.blade.php` + `MenuController`):**
  - Allow each hotel to override **Custom Name** and **Custom Icon** for their own TVs.
- **API (`MenuResolverService.php`):**
  - Resolve `name` and `icon` (Hotel override → Super Admin default → fallback) so `data.json` serves full icon URLs and names with zero hardcoding.

### 1.2 Dynamic Flight Terminals (`TvFlightController` / `FlightService`)
- Inspect upstream flight API response for `terminal` field:
  - If airport has only 1 terminal (e.g., Goa `GOX` / `GOI`), normalize/return `T1` only (never fake `T2`).
  - If airport has 2+ terminals (e.g., `BOM`, `DEL`), preserve real `T1`/`T2`/`T3`.
  - If terminal is missing/null, return `-`.

### 1.3 Structured `promo_channels` (`hotel_info.blade.php`, `ProfileController.php`, `TvLoginResource.php`)
- Update `hotel_admins.promo_channels` JSON structure:
  ```json
  {
    "property": "W Hotel",
    "location": "Panjim",
    "bannerDisplaySeconds": 5,
    "channels": [
      {
        "channelNo": "1",
        "title": "Welcome to W Vision",
        "description": "...",
        "url": "...",
        "localFallback": "..."
      }
    ]
  }
  ```
- Update **Hotel Admin -> Profile & Media** UI with **Channel 1–5** cards (`title`, `description`, `url`, `localFallback`) + `bannerDisplaySeconds` input.

---

## Phase 2: TV Theme (`tv_template_v2.0.1`)

### 2.1 Menu & Videos Cleanup (`menuData.js`, `app.js`, `index.html`)
- Restore `"Hotel Menu"` → **`Hotel Info`** (`hotel_menu`) and use dynamic `name` & `icon` from `data.json` without overriding them in JS.
- Completely remove `Videos` menu item and `HOTEL VIDEOS` grid/modal from `menuData.js`, `app.js`, and `index.html`.

### 2.2 Global Header & Consistent Page Headings (`index.html`)
- **Remove top-left `← BACK` button** from all sub-pages (`currentView !== 'home'`).
- Keep **Hotel Logo** (`max-h-24`) at the exact same size & top-center position on all pages.
- Place **Page Heading** (`ABOUT US`, `AMENITIES`, `BAR & RESTAURANT`, `OUR CITY`, `FLIGHTS`, `WEATHER`, `LANGUAGE`, `APPLICATIONS`) directly below the Logo at the exact same vertical position and font style on every page.

### 2.3 Flights Page (`index.html` / `flights.js`)
- Add **`FLIGHTS`** heading below Logo.
- Display dynamic terminal (`T1`, `T2`, or `-` from backend API — Goa shows `T1` only).
- Remove `Live Radar Feed • 10 Flights Scheduled` from top-right of lower box and move **`LAST SYNCED` + `REFRESH`** down to that position.
- Remove `OK SELECT / REFRESH / PAGE` from bottom bar.
- Clamp mouse/D-Pad focus inside the flights table so focus never escapes off-screen.

### 2.4 Weather Page (`index.html` / `weather.js`)
- Add **`WEATHER`** heading below Logo.
- Increase font sizes and contrast for TV readability.
- Replace Compass icon with clean **Windsock** SVG icon for Wind Speed, plus matching crisp SVG icons for Thermometer, Humidity, and Pressure.
- Remove **AQI vignette strip** (`Poor, Moderate, Good`), remove **`City Panjim`** from bottom-left, remove **`Press OK to Refresh`**, and remove **`Back for Menu`** from bottom-left.

---

## Phase 3: DishTV APK (`Hotel_TV_App - Dish_Tv`)

### 3.1 `PromoExoPlayerActivity.kt` + TV-Channel Banner Overlay
- Pass `propertyName` (`hotel.hotel_name`), `logoUrl` (`hotel.media.logo_image`), `bannerDisplaySeconds`, and `channels` array from `app.js` → `bridge.js` → `flutter_bridge_handler.dart` → `MainActivity.kt` → `PromoExoPlayerActivity.kt`.
- Render a **transparent bottom banner overlay** (`WebView` with `setBackgroundColor(Color.TRANSPARENT)`) over `PlayerView` (`ExoPlayer`) matching the exact promo banner design:
  - Dynamic Hotel Logo + `Home Channel <n>` + **Dynamic Property Name** (`hotel.hotel_name`)
  - Channel `title` + `description` + red progress bar
  - Slides up for `bannerDisplaySeconds` (default `5s`) on channel start/switch (`UP`/`DOWN`/`CH+`/`CH-`), then slides down smoothly.

---

## Verification Plan
- **Backend:** `php -l` on modified PHP files + verify `TvLoginResource` JSON output.
- **Theme:** `node -c` on `app.js`, `flights.js`, `weather.js`, `bridge.js` + visual check on TV via ADB `screencap`.
- **APK:** `flutter build apk --release --target-platform android-arm --obfuscate --split-debug-info=build/debug-info` + test on `192.168.1.116:5555`.
