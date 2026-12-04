<?php

namespace App\Services;

use App\Models\HotelAdmin;
use App\Models\ConnectedDevice;
use Illuminate\Support\Facades\Log;

class MenuResolverService
{
    /**
     * Master catalog of known menu items with their default labels, icons, and container flags.
     *
     * @return array<string, array{name: string, icon: string, is_container: bool}>
     */
    public static function getItemCatalog(): array
    {
        return [
            'hotel_menu'           => ['name' => 'Hotel Information', 'icon' => 'assets/images/icons/hotelinfo.png', 'is_container' => true],
            'amenities'            => ['name' => 'Amenities', 'icon' => 'assets/images/icons/amenities.png', 'is_container' => false],
            'room_info'            => ['name' => 'About Us', 'icon' => 'assets/images/icons/about_us.png', 'is_container' => false],
            'hotel_info'           => ['name' => 'Bar & Restaurant', 'icon' => 'assets/images/icons/restaurants.png', 'is_container' => false],
            'apps'                 => ['name' => 'Applications', 'icon' => 'assets/images/icons/apps.png', 'is_container' => false],
            'language'             => ['name' => 'Language', 'icon' => 'assets/images/icons/languages.png', 'is_container' => false],
            'livetv'               => ['name' => 'Live TV', 'icon' => 'assets/images/icons/livetv.png', 'is_container' => false],
            'flights'              => ['name' => 'Flights', 'icon' => 'assets/images/icons/flights.png', 'is_container' => false],
            'weather'              => ['name' => 'Weather', 'icon' => 'assets/images/icons/weather.png', 'is_container' => false],
            'settings'             => ['name' => 'Settings', 'icon' => 'assets/images/icons/settings.png', 'is_container' => false],
            'input'                => ['name' => 'TV Input', 'icon' => 'assets/images/icons/input.png', 'is_container' => false],
            'ourcity'              => ['name' => 'Our City', 'icon' => 'assets/images/icons/ourcity.png', 'is_container' => false],
            'screen_cast'          => ['name' => 'Screen Cast', 'icon' => 'assets/images/icons/cast.png', 'is_container' => false],
        ];
    }

    /**
     * Standard nested default menu tree matching window.MENU_DATA specification.
     * Fetches custom Super Admin default menu if configured in AppSetting, otherwise falls back to hardcoded defaults.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getDefaultMenus(): array
    {
        try {
            $settings = \App\Models\AppSetting::getSettings();
            if ($settings && !empty($settings->default_menu_settings) && is_array($settings->default_menu_settings)) {
                return (new self())->resolveTree($settings->default_menu_settings);
            }
        } catch (\Throwable $e) {
            // Graceful fallback to factory defaults
        }

        return self::getHardcodedDefaultMenus();
    }

    /**
     * Hardcoded base factory default menu tree.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getHardcodedDefaultMenus(): array
    {
        return [
            [
                'id' => 'hotel_menu',
                'name' => 'Hotel Information',
                'icon' => 'assets/images/icons/hotelinfo.png',
                'status' => 'show',
                'sub_menus' => [
                    [
                        'id' => 'room_info',
                        'name' => 'About Us',
                        'icon' => 'assets/images/icons/about_us.png',
                        'status' => 'show',
                    ],
                    [
                        'id' => 'amenities',
                        'name' => 'Amenities',
                        'icon' => 'assets/images/icons/amenities.png',
                        'status' => 'show',
                    ],
                    [
                        'id' => 'hotel_info',
                        'name' => 'Bar & Restaurant',
                        'icon' => 'assets/images/icons/restaurants.png',
                        'status' => 'show',
                    ],
                ],
            ],
            [
                'id' => 'apps',
                'name' => 'Applications',
                'icon' => 'assets/images/icons/apps.png',
                'status' => 'show',
            ],
            [
                'id' => 'language',
                'name' => 'Language',
                'icon' => 'assets/images/icons/languages.png',
                'status' => 'show',
            ],
            [
                'id' => 'livetv',
                'name' => 'Live TV',
                'icon' => 'assets/images/icons/livetv.png',
                'status' => 'show',
            ],
            [
                'id' => 'flights',
                'name' => 'Flights',
                'icon' => 'assets/images/icons/flights.png',
                'status' => 'show',
            ],
            [
                'id' => 'weather',
                'name' => 'Weather',
                'icon' => 'assets/images/icons/weather.png',
                'status' => 'show',
            ],
            [
                'id' => 'settings',
                'name' => 'Settings',
                'icon' => 'assets/images/icons/settings.png',
                'status' => 'show',
            ],
            [
                'id' => 'input',
                'name' => 'TV Input',
                'icon' => 'assets/images/icons/input.png',
                'status' => 'show',
            ],
            [
                'id' => 'ourcity',
                'name' => 'Our City',
                'icon' => 'assets/images/icons/ourcity.png',
                'status' => 'show',
            ],
            [
                'id' => 'screen_cast',
                'name' => 'Screen Cast',
                'icon' => 'assets/images/icons/cast.png',
                'status' => 'show',
            ],
        ];
    }

    /**
     * Resolve menu hierarchy payload for a specific TV device adhering to priority:
     * 1. Room/Device Overrides
     * 2. Hotel Global Default
     * 3. Fallback: Default full nested menu tree with all 'show'
     *
     * @param ConnectedDevice $device
     * @param HotelAdmin $hotel
     * @return array<int, array<string, mixed>>
     */
    public function getResolvedMenusForDevice(ConnectedDevice $device, HotelAdmin $hotel): array
    {
        try {
            $hotel->loadMissing('plan');
            $plan = $hotel->plan;

            if (!is_null($device->menu_overrides) && is_array($device->menu_overrides)) {
                $rawTree = $this->resolveTree($device->menu_overrides);
            } elseif (!is_null($hotel->global_menu_settings) && is_array($hotel->global_menu_settings)) {
                $rawTree = $this->resolveTree($hotel->global_menu_settings);
            } else {
                $rawTree = self::getDefaultMenus();
            }

            $resolved = $this->applyPlanPermissions($rawTree, $plan);
            return $this->formatTreeIcons($resolved);
        } catch (\Throwable $e) {
            Log::error('MenuResolverService@getResolvedMenusForDevice Error: ' . $e->getMessage(), [
                'device_id' => $device->id ?? null,
                'hotel_id' => $hotel->id ?? null,
            ]);

            return $this->formatTreeIcons(self::getDefaultMenus());
        }
    }

    /**
     * Enforce Plan level permission boundaries on the menu tree.
     * Any feature/menu disabled in the Hotel's active Plan has its status set to 'hide'.
     */
    public function applyPlanPermissions(array $tree, ?\App\Models\Plan $plan): array
    {
        if (!$plan) {
            return $tree;
        }

        foreach ($tree as &$node) {
            $nodeId = $node['id'] ?? '';

            if (!empty($node['sub_menus']) && is_array($node['sub_menus'])) {
                $hasVisibleChild = false;
                foreach ($node['sub_menus'] as &$sub) {
                    $subId = $sub['id'] ?? '';
                    if (!$plan->hasMenu($subId)) {
                        $sub['status'] = 'hide';
                    }
                    if (($sub['status'] ?? 'show') === 'show') {
                        $hasVisibleChild = true;
                    }
                }
                unset($sub);

                // If all children are hidden, hide parent container as well
                if (!$hasVisibleChild) {
                    $node['status'] = 'hide';
                }
            } else {
                // Leaf menu node
                if ($nodeId === 'apps' && (!$plan->hasOtt() || !$plan->hasMenu('apps'))) {
                    $node['status'] = 'hide';
                } elseif (!$plan->hasMenu($nodeId)) {
                    $node['status'] = 'hide';
                }
            }
        }
        unset($node);

        return $tree;
    }

    /**
     * Resolve tree whether stored as a structured nested array or legacy flat key-value status map.
     *
     * @param array $settings
     * @return array<int, array<string, mixed>>
     */
    public function resolveTree(array $settings): array
    {
        // Check if settings is a flat key-value map (legacy format e.g. ['flights' => 'hide'])
        $isFlatMap = false;
        foreach ($settings as $k => $v) {
            if (is_string($k) && is_string($v)) {
                $isFlatMap = true;
                break;
            }
        }

        if ($isFlatMap) {
            return $this->applyFlatStatusToDefaultTree($settings);
        }

        return $this->sanitizeTree($settings);
    }

    /**
     * Sanitize and normalize a nested menu tree submitted by UI or stored in DB.
     *
     * @param array $tree
     * @return array<int, array<string, mixed>>
     */
    public function sanitizeTree(array $tree): array
    {
        $catalog = self::getItemCatalog();
        $normalized = [];

        foreach ($tree as $item) {
            if (!is_array($item) || empty($item['id'])) {
                continue;
            }

            $id = (string) $item['id'];

            // If an older tree has interactive_services, unpack its sub_menus to top-level
            if ($id === 'interactive_services') {
                if (isset($item['sub_menus']) && is_array($item['sub_menus'])) {
                    foreach ($item['sub_menus'] as $subItem) {
                        if (!is_array($subItem) || empty($subItem['id'])) {
                            continue;
                        }
                        $subId = (string) $subItem['id'];
                        $subMeta = $catalog[$subId] ?? [
                            'name' => ucwords(str_replace('_', ' ', $subId)),
                            'icon' => 'assets/images/icons/hotelinfo.png',
                            'is_container' => false,
                        ];

                        $normalized[] = [
                            'id' => $subId,
                            'name' => $subMeta['name'],
                            'icon' => !empty($subItem['icon']) ? (string) $subItem['icon'] : $subMeta['icon'],
                            'status' => (isset($subItem['status']) && $subItem['status'] === 'hide') ? 'hide' : 'show',
                        ];
                    }
                }
                continue;
            }

            $meta = $catalog[$id] ?? [
                'name' => ucwords(str_replace('_', ' ', $id)),
                'icon' => 'assets/images/icons/hotelinfo.png',
                'is_container' => !empty($item['sub_menus']),
            ];

            // Preserve custom name if provided, otherwise fall back to catalog default
            $itemName = !empty($item['name']) ? trim((string) $item['name']) : $meta['name'];

            $node = [
                'id' => $id,
                'name' => $itemName,
                'icon' => !empty($item['icon']) ? $this->normalizeIconPath((string) $item['icon']) : $meta['icon'],
                'status' => (isset($item['status']) && $item['status'] === 'hide') ? 'hide' : 'show',
            ];

            if (isset($item['sub_menus']) && is_array($item['sub_menus'])) {
                $subMenus = [];
                foreach ($item['sub_menus'] as $subItem) {
                    if (!is_array($subItem) || empty($subItem['id'])) {
                        continue;
                    }
                    $subId = (string) $subItem['id'];
                    $subMeta = $catalog[$subId] ?? [
                        'name' => ucwords(str_replace('_', ' ', $subId)),
                        'icon' => 'assets/images/icons/hotelinfo.png',
                        'is_container' => false,
                    ];

                    $subName = !empty($subItem['name']) ? trim((string) $subItem['name']) : $subMeta['name'];

                    $subMenus[] = [
                        'id' => $subId,
                        'name' => $subName,
                        'icon' => !empty($subItem['icon']) ? $this->normalizeIconPath((string) $subItem['icon']) : $subMeta['icon'],
                        'status' => (isset($subItem['status']) && $subItem['status'] === 'hide') ? 'hide' : 'show',
                    ];
                }

                // Strictly enforce sub-menu order under Hotel Information: About Us (1) -> Amenities (2) -> Bar & Restaurant (3)
                if ($id === 'hotel_menu' && !empty($subMenus)) {
                    $subOrderMap = [
                        'room_info'  => 1,
                        'amenities'  => 2,
                        'hotel_info' => 3,
                    ];
                    usort($subMenus, function ($a, $b) use ($subOrderMap) {
                        $posA = $subOrderMap[$a['id']] ?? 99;
                        $posB = $subOrderMap[$b['id']] ?? 99;
                        return $posA <=> $posB;
                    });
                }

                $node['sub_menus'] = $subMenus;
            }

            $normalized[] = $node;
        }

        // Strictly enforce top-level menu sequence
        $topOrderMap = [
            'hotel_menu'  => 1,
            'apps'        => 2,
            'language'    => 3,
            'livetv'      => 4,
            'flights'     => 5,
            'weather'     => 6,
            'settings'    => 7,
            'input'       => 8,
            'ourcity'     => 9,
            'screen_cast' => 10,
        ];
        usort($normalized, function ($a, $b) use ($topOrderMap) {
            $posA = $topOrderMap[$a['id']] ?? 99;
            $posB = $topOrderMap[$b['id']] ?? 99;
            return $posA <=> $posB;
        });

        return !empty($normalized) ? $normalized : self::getDefaultMenus();
    }

    /**
     * Map legacy flat key-value settings onto the default nested tree.
     */
    private function applyFlatStatusToDefaultTree(array $flatMap): array
    {
        $defaultTree = self::getDefaultMenus();
        foreach ($defaultTree as &$parent) {
            $parentId = $parent['id'];
            if (isset($flatMap[$parentId])) {
                $parent['status'] = $flatMap[$parentId] === 'hide' ? 'hide' : 'show';
            }

            if (!empty($parent['sub_menus']) && is_array($parent['sub_menus'])) {
                foreach ($parent['sub_menus'] as &$child) {
                    $childId = $child['id'];
                    if (isset($flatMap[$childId])) {
                        $child['status'] = $flatMap[$childId] === 'hide' ? 'hide' : 'show';
                    }
                }
            }
        }

        return $defaultTree;
    }

    /**
     * Normalize an icon path for storage (strip app URL prefix if present).
     */
    private function normalizeIconPath(string $icon): string
    {
        $icon = trim($icon);
        $baseUrl = rtrim(url('/'), '/') . '/';
        if (str_starts_with($icon, $baseUrl)) {
            return ltrim(substr($icon, strlen($baseUrl)), '/');
        }
        return $icon;
    }

    /**
     * Format all icon paths in a resolved menu tree to full asset() URLs for TV JSON output.
     */
    public function formatTreeIcons(array $tree): array
    {
        foreach ($tree as &$node) {
            if (!empty($node['icon'])) {
                $icon = ltrim((string) $node['icon'], '/');
                if (!str_starts_with($icon, 'http://') && !str_starts_with($icon, 'https://') && !str_starts_with($icon, 'assets/')) {
                    $node['icon'] = asset($icon);
                }
            }
            if (!empty($node['sub_menus']) && is_array($node['sub_menus'])) {
                foreach ($node['sub_menus'] as &$sub) {
                    if (!empty($sub['icon'])) {
                        $subIcon = ltrim((string) $sub['icon'], '/');
                        if (!str_starts_with($subIcon, 'http://') && !str_starts_with($subIcon, 'https://') && !str_starts_with($subIcon, 'assets/')) {
                            $sub['icon'] = asset($subIcon);
                        }
                    }
                }
                unset($sub);
            }
        }
        unset($node);

        return $tree;
    }
}
