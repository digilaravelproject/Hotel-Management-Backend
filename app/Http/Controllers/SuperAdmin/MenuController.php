<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\HotelAdmin;
use App\Services\MenuResolverService;
use App\Events\TvConfigUpdatedEvent;
use Illuminate\Support\Facades\Log;

class MenuController extends Controller
{
    protected MenuResolverService $menuResolver;

    public function __construct(MenuResolverService $menuResolver)
    {
        $this->menuResolver = $menuResolver;
    }

    /**
     * Show the Menu Hierarchy & Visibility builder for a specific hotel.
     */
    public function edit(int $hotelId)
    {
        try {
            $hotel = HotelAdmin::findOrFail($hotelId);
            $currentTree = $this->menuResolver->resolveTree($hotel->global_menu_settings ?? []);
            $defaultTree = MenuResolverService::getDefaultMenus();
            $itemCatalog = MenuResolverService::getItemCatalog();

            // Fetch Active Theme for this Hotel
            $selectedThemeId = (int) ($hotel->selected_theme_id ?? 1);
            $activeTemplate = \App\Models\TvTemplate::where('theme_id', $selectedThemeId)
                ->where('is_active', true)
                ->orderBy('id', 'desc')
                ->first()
                ?? \App\Models\TvTemplate::where('theme_id', $selectedThemeId)->orderBy('id', 'desc')->first()
                ?? \App\Models\TvTemplate::where('is_active', true)->orderBy('id', 'desc')->first();

            $themePreviewUrl = ($activeTemplate && !empty($activeTemplate->extracted_path)) 
                ? route('super-admin.hotels.theme-preview', $hotel->id) 
                : null;

            $themePreviewImage = ($activeTemplate && !empty($activeTemplate->preview_image)) ? asset($activeTemplate->preview_image) : null;
            $themeName = $activeTemplate ? ($activeTemplate->theme_name ?? 'Theme #' . $activeTemplate->theme_id) : ('Theme #' . $selectedThemeId);
            $themeVersion = $activeTemplate ? $activeTemplate->version : '1.0';

            return view('super_admin.hotels.menus', compact(
                'hotel', 
                'currentTree', 
                'defaultTree', 
                'itemCatalog',
                'selectedThemeId',
                'activeTemplate',
                'themePreviewUrl',
                'themePreviewImage',
                'themeName',
                'themeVersion'
            ));
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@edit Error: ' . $e->getMessage(), [
                'hotel_id' => $hotelId,
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('super-admin.hotels.index')->with('error', 'Unable to load hotel menus: ' . $e->getMessage());
        }
    }

    /**
     * Update Menu Hierarchy & Visibility for a specific hotel.
     */
    public function update(Request $request, int $hotelId)
    {
        try {
            $hotel = HotelAdmin::findOrFail($hotelId);

            $rawMenus = $request->input('menus_hierarchy');
            if (is_string($rawMenus)) {
                $decoded = json_decode($rawMenus, true);
                $rawMenus = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
            }

            if (!is_array($rawMenus) || empty($rawMenus)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid or empty menu hierarchy provided.'
                ], 422);
            }

            $sanitizedTree = $this->menuResolver->sanitizeTree($rawMenus);

            $hotel->update([
                'global_menu_settings' => $sanitizedTree,
            ]);

            try {
                event(new TvConfigUpdatedEvent($hotel->id, 'MENU', null, ['action' => 'update']));
            } catch (\Throwable $eventEx) {
                Log::warning('TvConfigUpdatedEvent dispatch failed: ' . $eventEx->getMessage());
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Hotel TV Menu hierarchy updated & synced in real-time!',
                    'data' => $sanitizedTree,
                ]);
            }

            return redirect()->back()->with('success', 'Hotel TV Menu hierarchy updated successfully.');
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@update Error: ' . $e->getMessage(), [
                'hotel_id' => $hotelId,
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to update hotel menus. Please check your configuration and try again.',
                ], 500);
            }

            return back()->with('error', 'Failed to update hotel menus. Please try again.');
        }
    }

    /**
     * Reset hotel menus back to system default.
     */
    public function reset(Request $request, int $hotelId)
    {
        try {
            $hotel = HotelAdmin::findOrFail($hotelId);
            $hotel->update([
                'global_menu_settings' => null,
            ]);

            try {
                event(new TvConfigUpdatedEvent($hotel->id, 'MENU', null, ['action' => 'reset']));
            } catch (\Throwable $eventEx) {
                Log::warning('TvConfigUpdatedEvent dispatch failed: ' . $eventEx->getMessage());
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Hotel menus reset to system default!',
                    'data' => MenuResolverService::getDefaultMenus(),
                ]);
            }

            return redirect()->back()->with('success', 'Hotel menus reset to system default successfully.');
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@reset Error: ' . $e->getMessage(), [
                'hotel_id' => $hotelId,
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to reset menus. Please try again.',
                ], 500);
            }

            return back()->with('error', 'Failed to reset menus. Please try again.');
        }
    }

    /**
     * Get JSON payload of this hotel's data for TV launcher consumption.
     */
    public function tvData(int $hotelId, Request $request)
    {
        $hotel = HotelAdmin::with(['plan', 'connectedDevices', 'primaryAirport', 'secondaryAirport'])->findOrFail($hotelId);
        $device = $hotel->connectedDevices()->first() ?? new \App\Models\ConnectedDevice([
            'room_no' => 'Suite 101',
            'device_id' => 'PREVIEW-TV-01',
            'mac_address' => '00:11:22:33:44:55',
            'ip_address' => '192.168.1.100',
            'model' => 'PaxTV Smart Display',
            'brand' => 'PaxTV Hospitality',
            'os_version' => 'Android TV 11',
            'is_demo' => false,
            'api_token' => 'PREVIEW_TOKEN',
        ]);

        $payload = (new \App\Http\Resources\TvLoginResource([
            'hotel' => $hotel,
            'device' => $device,
            'message' => 'Hotel TV Data for ' . $hotel->hotel_name,
        ]))->toArray($request);

        return response()->json($payload);
    }

    /**
     * Render the active theme for this hotel with this hotel's data.json injected in real-time.
     */
    public function themePreview(int $hotelId, Request $request)
    {
        $hotel = HotelAdmin::with(['plan', 'connectedDevices', 'primaryAirport', 'secondaryAirport'])->findOrFail($hotelId);
        $selectedThemeId = (int) ($hotel->selected_theme_id ?? 1);

        $activeTemplate = \App\Models\TvTemplate::where('theme_id', $selectedThemeId)
            ->where('is_active', true)
            ->orderBy('id', 'desc')
            ->first()
            ?? \App\Models\TvTemplate::where('theme_id', $selectedThemeId)->orderBy('id', 'desc')->first()
            ?? \App\Models\TvTemplate::where('is_active', true)->orderBy('id', 'desc')->first();

        if (!$activeTemplate || empty($activeTemplate->extracted_path)) {
            return response(
                '<div style="font-family:sans-serif;display:flex;flex-direction:column;align-items:center;justify-content:center;height:100vh;background:#0d0926;color:#fff;text-align:center;padding:20px;">' .
                '<h2 style="margin:0 0 10px;font-size:20px;color:#f59e0b;">Theme #' . $selectedThemeId . ' Not Uploaded</h2>' .
                '<p style="color:#94a3b8;font-size:13px;max-width:400px;line-height:1.5;">Please upload a template ZIP archive in the Super Admin Templates section for Theme #' . $selectedThemeId . ' to activate live preview.</p>' .
                '</div>',
                200
            )->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $indexPath = public_path($activeTemplate->extracted_path . '/index.html');
        if (!file_exists($indexPath)) {
            $indexPath = public_path($activeTemplate->extracted_path . '/index.htm');
        }

        if (!file_exists($indexPath)) {
            return response(
                '<div style="font-family:sans-serif;display:flex;flex-direction:column;align-items:center;justify-content:center;height:100vh;background:#0d0926;color:#fff;text-align:center;padding:20px;">' .
                '<h2 style="margin:0 0 10px;font-size:20px;color:#ef4444;">index.html Not Found</h2>' .
                '<p style="color:#94a3b8;font-size:13px;max-width:400px;line-height:1.5;">The extracted theme directory does not contain index.html.</p>' .
                '</div>',
                200
            )->header('Content-Type', 'text/html; charset=UTF-8');
        }

        $html = file_get_contents($indexPath);

        // Build real hotel data
        $device = $hotel->connectedDevices()->first() ?? new \App\Models\ConnectedDevice([
            'room_no' => 'Suite 101',
            'device_id' => 'PREVIEW-TV-01',
            'mac_address' => '00:11:22:33:44:55',
            'ip_address' => '192.168.1.100',
            'model' => 'PaxTV Smart Display',
            'brand' => 'PaxTV Hospitality',
            'os_version' => 'Android TV 11',
            'is_demo' => false,
            'api_token' => 'PREVIEW_TOKEN',
        ]);

        $payload = (new \App\Http\Resources\TvLoginResource([
            'hotel' => $hotel,
            'device' => $device,
            'message' => 'Hotel TV Data for ' . $hotel->hotel_name,
        ]))->toArray($request);

        $jsonPayload = json_encode($payload, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);
        $baseHref = asset($activeTemplate->extracted_path) . '/';

        $injectionScript = <<<HTML
<base href="{$baseHref}">
<script>
    (function() {
        var hotelData = {$jsonPayload};
        window.HOTEL_DATA = hotelData;
        window.TV_DATA = hotelData;
        window.DATA = hotelData;
        window.MENU_DATA = (hotelData && hotelData.data && hotelData.data.menus) ? hotelData.data.menus : [];
        try {
            localStorage.setItem('tv_data', JSON.stringify(hotelData));
            localStorage.setItem('hotel_data', JSON.stringify(hotelData));
            localStorage.setItem('hotel_name', hotelData.data ? hotelData.data.hotel.hotel_name : '');
        } catch(e) {}

        // Intercept XMLHttpRequest for data.json
        var origXHR = window.XMLHttpRequest;
        function customXHR() {
            var xhr = new origXHR();
            var origOpen = xhr.open;
            xhr.open = function(method, url) {
                if (typeof url === 'string' && (url.indexOf('data.json') !== -1 || url.indexOf('tv_data.json') !== -1)) {
                    this._isDataJson = true;
                }
                return origOpen.apply(this, arguments);
            };
            var origSend = xhr.send;
            xhr.send = function() {
                if (this._isDataJson) {
                    var self = this;
                    setTimeout(function() {
                        Object.defineProperty(self, 'status', { value: 200, writable: false });
                        Object.defineProperty(self, 'statusText', { value: 'OK', writable: false });
                        Object.defineProperty(self, 'responseText', { value: JSON.stringify(hotelData), writable: false });
                        Object.defineProperty(self, 'response', { value: JSON.stringify(hotelData), writable: false });
                        Object.defineProperty(self, 'readyState', { value: 4, writable: false });
                        if (typeof self.onreadystatechange === 'function') self.onreadystatechange();
                        if (typeof self.onload === 'function') self.onload();
                    }, 10);
                    return;
                }
                return origSend.apply(this, arguments);
            };
            return xhr;
        }
        window.XMLHttpRequest = customXHR;

        // Intercept fetch for data.json
        if (window.fetch) {
            var origFetch = window.fetch;
            window.fetch = function(input, init) {
                var url = (typeof input === 'string') ? input : (input && input.url ? input.url : '');
                if (url && (url.indexOf('data.json') !== -1 || url.indexOf('tv_data.json') !== -1)) {
                    return Promise.resolve(new Response(JSON.stringify(hotelData), {
                        status: 200,
                        headers: { 'Content-Type': 'application/json' }
                    }));
                }
                return origFetch.apply(this, arguments);
            };
        }

        // Listen for real-time menu updates from same-origin parent builder only
        window.addEventListener('message', function(ev) {
            if (ev.origin !== window.location.origin) {
                return;
            }
            if (ev.data && ev.data.type === 'UPDATE_MENU') {
                var updatedMenus = ev.data.menus;
                window.MENU_DATA = updatedMenus;
                if (window.HOTEL_DATA && window.HOTEL_DATA.data) {
                    window.HOTEL_DATA.data.menus = updatedMenus;
                }
                try {
                    localStorage.setItem('tv_data', JSON.stringify(window.HOTEL_DATA));
                } catch(e) {}
                
                if (typeof window.onMenuConfigUpdate === 'function') {
                    window.onMenuConfigUpdate(updatedMenus);
                } else if (typeof window.renderNavigation === 'function') {
                    window.renderNavigation(updatedMenus);
                } else if (typeof window.initMenus === 'function') {
                    window.initMenus(updatedMenus);
                }
            }
        });
    })();
</script>
HTML;

        // Insert injection script right after <head> or at top
        if (stripos($html, '<head>') !== false) {
            $html = preg_replace('/<head>/i', "<head>\n" . $injectionScript, $html, 1);
        } else {
            $html = $injectionScript . "\n" . $html;
        }

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /**
     * Show Master Default TV Menu Hierarchy builder for Super Admin.
     */
    public function defaultIndex()
    {
        try {
            $settings = \App\Models\AppSetting::getSettings();
            $currentTree = MenuResolverService::getDefaultMenus();
            $defaultTree = MenuResolverService::getHardcodedDefaultMenus();
            $itemCatalog = MenuResolverService::getItemCatalog();

            // Fetch Active Theme for preview
            $selectedThemeId = (int) ($settings->default_theme_id ?? 1);
            $activeTemplate = \App\Models\TvTemplate::where('theme_id', $selectedThemeId)
                ->where('is_active', true)
                ->orderBy('id', 'desc')
                ->first()
                ?? \App\Models\TvTemplate::where('theme_id', $selectedThemeId)->orderBy('id', 'desc')->first()
                ?? \App\Models\TvTemplate::where('is_active', true)->orderBy('id', 'desc')->first();

            $themePreviewUrl = ($activeTemplate && !empty($activeTemplate->extracted_path)) 
                ? route('super-admin.templates.preview', $activeTemplate->id) 
                : null;

            $themePreviewImage = ($activeTemplate && !empty($activeTemplate->preview_image)) ? asset($activeTemplate->preview_image) : null;
            $themeName = $activeTemplate ? ($activeTemplate->theme_name ?? 'Theme #' . $activeTemplate->theme_id) : ('Theme #' . $selectedThemeId);
            $themeVersion = $activeTemplate ? $activeTemplate->version : '1.0';

            $totalHotelsCount = \App\Models\HotelAdmin::count();
            $hotelsWithCustomMenus = \App\Models\HotelAdmin::whereNotNull('global_menu_settings')->count();
            $hotelsWithDefaultMenus = max(0, $totalHotelsCount - $hotelsWithCustomMenus);

            return view('super_admin.menus.default', compact(
                'settings',
                'currentTree', 
                'defaultTree', 
                'itemCatalog',
                'selectedThemeId',
                'activeTemplate',
                'themePreviewUrl',
                'themePreviewImage',
                'themeName',
                'themeVersion',
                'totalHotelsCount',
                'hotelsWithCustomMenus',
                'hotelsWithDefaultMenus'
            ));
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@defaultIndex Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            return redirect()->route('super-admin.dashboard')->with('error', 'Unable to load default menus: ' . $e->getMessage());
        }
    }

    /**
     * Update Master Default TV Menu Hierarchy in AppSetting.
     */
    public function updateDefault(Request $request)
    {
        try {
            $rawMenus = $request->input('menus_hierarchy');
            if (is_string($rawMenus)) {
                $decoded = json_decode($rawMenus, true);
                $rawMenus = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [];
            }

            if (!is_array($rawMenus) || empty($rawMenus)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid or empty menu hierarchy provided.'
                ], 422);
            }

            $sanitizedTree = $this->menuResolver->sanitizeTree($rawMenus);

            $settings = \App\Models\AppSetting::getSettings();
            $settings->update([
                'default_menu_settings' => $sanitizedTree,
            ]);
            \App\Models\AppSetting::flushSettingsCache();

            $applyToAll = $request->boolean('apply_to_all');
            $updatedHotelsCount = 0;

            if ($applyToAll) {
                // Apply master default template to all hotels while preserving each hotel's custom menu overrides
                $hotels = \App\Models\HotelAdmin::all();
                foreach ($hotels as $hotel) {
                    $existing = is_array($hotel->global_menu_settings) ? $hotel->global_menu_settings : [];
                    if (empty($existing)) {
                        $hotel->update(['global_menu_settings' => $sanitizedTree]);
                        $updatedHotelsCount++;
                        continue;
                    }

                    $existingById = [];
                    foreach ($existing as $exItem) {
                        if (!empty($exItem['id'])) {
                            $existingById[$exItem['id']] = $exItem;
                        }
                        if (!empty($exItem['sub_menus']) && is_array($exItem['sub_menus'])) {
                            foreach ($exItem['sub_menus'] as $exSub) {
                                if (!empty($exSub['id'])) {
                                    $existingById[$exSub['id']] = $exSub;
                                }
                            }
                        }
                    }

                    $mergedTree = array_map(function ($node) use ($existingById) {
                        $ex = $existingById[$node['id']] ?? null;
                        $exIconPath = ltrim((string) ($ex['icon'] ?? ''), '/');
                        if ($ex && (!empty($ex['is_custom']) || !empty($ex['custom_name']) || !empty($ex['custom_icon']) || str_starts_with($exIconPath, 'uploads/menu_icons/') || str_starts_with($exIconPath, 'images/menu_icons/'))) {
                            $node['name'] = $ex['name'] ?? $node['name'];
                            $node['icon'] = $ex['icon'] ?? $node['icon'];
                        }
                        if (!empty($node['sub_menus']) && is_array($node['sub_menus'])) {
                            $node['sub_menus'] = array_map(function ($sub) use ($existingById) {
                                $exSub = $existingById[$sub['id']] ?? null;
                                $exSubIconPath = ltrim((string) ($exSub['icon'] ?? ''), '/');
                                if ($exSub && (!empty($exSub['is_custom']) || !empty($exSub['custom_name']) || !empty($exSub['custom_icon']) || str_starts_with($exSubIconPath, 'uploads/menu_icons/') || str_starts_with($exSubIconPath, 'images/menu_icons/'))) {
                                    $sub['name'] = $exSub['name'] ?? $sub['name'];
                                    $sub['icon'] = $exSub['icon'] ?? $sub['icon'];
                                }
                                return $sub;
                            }, $node['sub_menus']);
                        }
                        return $node;
                    }, $sanitizedTree);

                    $hotel->update(['global_menu_settings' => $mergedTree]);
                    $updatedHotelsCount++;
                }
            }

            // Invalidate TV caches across all hotels in real-time
            \App\Services\TvVersionCacheService::clearAllHotelsCache();

            $msg = $applyToAll
                ? "Master Default Menu updated and successfully applied to all {$updatedHotelsCount} hotels!"
                : "Master Default Menu updated successfully. All hotels using default menus are now synced.";

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => $msg,
                    'data' => $sanitizedTree,
                    'applied_to_all' => $applyToAll,
                    'hotels_count' => $updatedHotelsCount,
                ]);
            }

            return redirect()->back()->with('success', $msg);
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@updateDefault Error: ' . $e->getMessage(), [
                'trace' => $e->getTraceAsString(),
            ]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to update master default menu. Please check your configuration and try again.',
                ], 500);
            }

            return back()->with('error', 'Failed to update master default menu. Please try again.');
        }
    }

    /**
     * Reset Master Default TV Menu back to original factory defaults.
     */
    public function resetDefault(Request $request)
    {
        try {
            $settings = \App\Models\AppSetting::getSettings();
            $settings->update([
                'default_menu_settings' => null,
            ]);
            \App\Models\AppSetting::flushSettingsCache();

            $applyToAll = $request->boolean('apply_to_all');
            if ($applyToAll) {
                \App\Models\HotelAdmin::query()->update([
                    'global_menu_settings' => null,
                ]);
            }

            \App\Services\TvVersionCacheService::clearAllHotelsCache();

            $factoryDefaults = MenuResolverService::getHardcodedDefaultMenus();

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Master TV Menu reset to original factory defaults!',
                    'data' => $factoryDefaults,
                ]);
            }

            return redirect()->back()->with('success', 'Master TV Menu reset to original factory defaults successfully.');
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@resetDefault Error: ' . $e->getMessage());

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Failed to reset master default menu.',
                ], 500);
            }

            return back()->with('error', 'Failed to reset master default menu.');
        }
    }

    /**
     * Upload and optimize a custom menu icon (max 200x200 px, max 350KB, .png/.webp/.svg).
     */
    public function uploadIcon(Request $request)
    {
        $request->validate([
            'icon' => 'required|file|mimes:png,webp,svg|max:350',
        ]);

        try {
            $path = \App\Helpers\ImageHelper::compressAndConvertToWebp(
                $request->file('icon'),
                'uploads/menu_icons',
                350,
                'menu_icon',
                200
            );

            return response()->json([
                'status' => 'success',
                'path' => $path,
                'url' => asset($path),
            ]);
        } catch (\Throwable $e) {
            Log::error('SuperAdmin\MenuController@uploadIcon Error: ' . $e->getMessage());

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to upload icon: ' . $e->getMessage(),
            ], 422);
        }
    }
}
