<?php

namespace App\Http\Resources;

use App\Models\Guest;
use App\Models\TvTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class TvLoginResource extends JsonResource
{
    /**
     * Disable JSON wrapping.
     */
    public static $wrap = null;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $hotel = $this['hotel'];
        $device = $this['device'];

        // Format slider images asset URLs
        $sliders = [];
        if ($hotel->slider_images && is_array($hotel->slider_images)) {
            foreach ($hotel->slider_images as $path) {
                $sliders[] = asset($path);
            }
        }

        $plan = $hotel->plan;
        $message = $this['message'] ?? 'TV logged in successfully.';

        // Look up active guest for the room and hotel
        $now = now();
        $activeGuest = Guest::query()->where('hotel_id', $hotel->id)
            ->where('room_number', $device->room_no)
            ->where('check_in_datetime', '<=', $now)
            ->where(function ($query) use ($now) {
                $query->whereNull('check_out_datetime')
                    ->orWhere('check_out_datetime', '>=', $now);
            })
            ->first();

        $guestInfo = $activeGuest ? [
            'name' => $activeGuest->name,
            'mobile_number' => $activeGuest->mobile_number,
            'check_in_datetime' => $activeGuest->check_in_datetime->toIso8601String(),
            'check_out_datetime' => $activeGuest->check_out_datetime ? $activeGuest->check_out_datetime->toIso8601String() : null,
        ] : null;

        // Fetch template details dynamically based on hotel's selected theme
        $selectedThemeId = (int) ($hotel->selected_theme_id ?? 1);

        $latest = TvTemplate::query()
            ->where('theme_id', '=', $selectedThemeId)
            ->where('is_active', '=', true)
            ->orderBy('id', 'desc')
            ->first();

        // Fallback to Theme 1 if selected theme has no active build
        if (!$latest && $selectedThemeId !== 1) {
            $latest = TvTemplate::query()
                ->where('theme_id', '=', 1)
                ->where('is_active', '=', true)
                ->orderBy('id', 'desc')
                ->first();
            if ($latest) {
                $selectedThemeId = (int) $latest->theme_id;
            }
        }

        $previous = $latest ? TvTemplate::query()
            ->where('theme_id', '=', $latest->theme_id)
            ->where('id', '<', $latest->id)
            ->orderBy('id', 'desc')
            ->first() : null;

        $ottResolver = app(\App\Services\OttResolverService::class);
        $activeOttList = $ottResolver->getActiveOttForDevice($device, $hotel);

        $menuResolver = app(\App\Services\MenuResolverService::class);
        $menusList = $menuResolver->formatTreeIcons($menuResolver->getResolvedMenusForDevice($device, $hotel));

        // Fetch active hotel amenities ordered by sr_no asc
        $amenities = \App\Models\Amenity::query()
            ->where('hotel_admin_id', $hotel->id)
            ->where('status', true)
            ->orderBy('sr_no', 'asc')
            ->get();

        $amenitiesList = [];
        foreach ($amenities as $amenity) {
            $amenitiesList[] = [
                'sr_no' => (int) $amenity->sr_no,
                'title' => $amenity->name,
                'description' => $amenity->description ?? '',
                'image_url' => $amenity->image ? asset($amenity->image) : null,
            ];
        }

        // Fetch active room info items ordered by sr_no asc
        $roomInfos = \App\Models\RoomInfo::query()
            ->where('hotel_admin_id', $hotel->id)
            ->where('status', true)
            ->orderBy('sr_no', 'asc')
            ->get();

        $roomInfoList = [];
        foreach ($roomInfos as $info) {
            $rawSpecs = $info->specifications;
            if (is_string($rawSpecs)) {
                $decoded = json_decode($rawSpecs, true);
                $rawSpecs = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) 
                    ? $decoded 
                    : array_map('trim', explode(',', $rawSpecs));
            }
            $cleanSpecs = is_array($rawSpecs) ? array_values(array_filter($rawSpecs, fn($val) => !empty(trim((string)$val)))) : [];

            $roomInfoList[] = [
                'sr_no' => (int) $info->sr_no,
                'title' => $info->title,
                'description' => $info->description ?? '',
                'specifications' => $cleanSpecs,
                'image_url' => $info->image ? asset($info->image) : null,
            ];
        }

        // Fetch active our city items ordered by sr_no asc
        $ourCityList = [];
        try {
            $ourCities = \App\Models\OurCity::query()
                ->where('hotel_admin_id', $hotel->id)
                ->where('status', true)
                ->orderBy('sr_no', 'asc')
                ->get();

            foreach ($ourCities as $city) {
                $rawAttractions = $city->attractions ?? $city->features ?? [];
                if (is_string($rawAttractions)) {
                    $decoded = json_decode($rawAttractions, true);
                    $rawAttractions = (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) ? $decoded : [$rawAttractions];
                }
                $cleanAttractions = is_array($rawAttractions) ? array_values(array_filter($rawAttractions)) : [];

                $ourCityList[] = [
                    'sr_no' => (int) $city->sr_no,
                    'title' => $city->title,
                    'description' => $city->description ?? '',
                    'attractions' => $cleanAttractions,
                    'image_url' => $city->image ? asset($city->image) : null,
                ];
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('TvLoginResource OurCity error: ' . $e->getMessage());
            $ourCityList = [];
        }

        // Format hotel facilities / hotel info list
        $hotelInfoList = [];
        if ($hotel->hotel_gallery_images && is_array($hotel->hotel_gallery_images)) {
            foreach ($hotel->hotel_gallery_images as $k => $item) {
                if (is_array($item)) {
                    $hotelInfoList[] = [
                        'sr_no' => (int) ($k + 1),
                        'title' => $item['title'] ?? ('Facility #' . ($k + 1)),
                        'description' => $item['description'] ?? '',
                        'features' => is_array($item['features'] ?? null) ? array_values($item['features']) : [],
                        'image_url' => !empty($item['image']) ? asset($item['image']) : null,
                    ];
                } else {
                    $hotelInfoList[] = [
                        'sr_no' => (int) ($k + 1),
                        'title' => 'Facility #' . ($k + 1),
                        'description' => '',
                        'features' => [],
                        'image_url' => asset($item),
                    ];
                }
            }
        }

        $now = now();

        return [
            'status' => true,
            'message' => $message,
            'server_time' => $now->toIso8601String(),
            'timestamp' => (int) (microtime(true) * 1000),
            'timezone' => config('app.timezone', 'Asia/Kolkata'),
            'utc_offset_seconds' => $now->offset,
            'data' => [
                'auth' => [
                    'token' => $device->api_token,
                    'is_demo' => (bool) $device->is_demo,
                    'demo_expires_at' => $device->demo_expires_at ? $device->demo_expires_at->toIso8601String() : null,
                    'demo_days_left' => $device->is_demo && $device->demo_expires_at ? max(0, (int) ceil(now()->diffInHours($device->demo_expires_at) / 24)) : null,
                ],
                'template' => [
                    'template_id' => $latest ? (int) $latest->theme_id : $selectedThemeId,
                    'latest_version' => $latest ? $latest->version : null,
                    'old_version' => $previous ? $previous->version : null,
                    'download_url' => $latest ? url(Storage::url($latest->file_path)) : null,
                    'uploaded_at' => $latest ? $latest->created_at->toIso8601String() : null,
                    'is_update_available' => (bool) $request->input('is_update_available', false),
                ],
                'device' => [
                    'room_no' => $device->room_no,
                    'device_id' => $device->device_id,
                    'mac_address' => $device->mac_address,
                    'ip_address' => $device->ip_address,
                    'model' => $device->model,
                    'brand' => $device->brand,
                    'os_version' => $device->os_version,
                ],
                'hotel' => [
                    'hotel_name' => $hotel->hotel_name,
                    'city' => $hotel->city ?? $hotel->hotel_location ?? 'New Delhi',
                    'hotel_location' => $hotel->hotel_location,
                    'timezone' => config('app.timezone', 'Asia/Kolkata'),
                    'description' => $hotel->description,
                    'owner_name' => $hotel->owner_name,
                    'email' => $hotel->email,
                    'phone' => $hotel->phone,
                    'emergency_contacts' => $hotel->emergency_contacts ?? (object) [],
                    'media' => [
                        'logo_image' => $hotel->hotel_logo ? asset($hotel->hotel_logo) : null,
                        'cover_image' => $hotel->hotel_image ? asset($hotel->hotel_image) : null,
                        'slider_images' => $sliders,
                        'promo_channels' => $this->formatPromoChannels($hotel),
                    ],
                    'active_plan' => [
                        'plan_name' => $plan ? $plan->name : 'N/A',
                        'plan_price' => $plan ? $plan->price : '0.00',
                        'purchase_date' => $hotel->purchase_date ? $hotel->purchase_date->toIso8601String() : ($hotel->created_at ? $hotel->created_at->toIso8601String() : null),
                        'expiry_date' => $hotel->expiry_date ? $hotel->expiry_date->toIso8601String() : ($hotel->created_at ? $hotel->created_at->copy()->addDays(30)->toIso8601String() : null),
                    ],
                ],
                'guest_info' => $guestInfo,
                'active_ott' => $activeOttList,
                'menus' => $menusList,
                'hotel_info' => $hotelInfoList,
                'facilities' => $hotelInfoList,
                'amenities' => $amenitiesList,
                'room_info' => $roomInfoList,
                'our_city' => $ourCityList,
                'airports' => [
                    'primary' => $hotel->primaryAirport ? [
                        'name' => $hotel->primaryAirport->name,
                        'iata_code' => $hotel->primaryAirport->iata_code,
                        'city' => $hotel->primaryAirport->city,
                    ] : null,
                    'secondary' => $hotel->secondaryAirport ? [
                        'name' => $hotel->secondaryAirport->name,
                        'iata_code' => $hotel->secondaryAirport->iata_code,
                        'city' => $hotel->secondaryAirport->city,
                    ] : null,
                ],
            ],
        ];
    }

    /**
     * Format promo_channels into structured { property, location, bannerDisplaySeconds, channels } payload.
     */
    private function formatPromoChannels($hotel): array
    {
        $raw = is_array($hotel->promo_channels) ? $hotel->promo_channels : [];
        $bannerDisplaySeconds = isset($raw['bannerDisplaySeconds']) ? max(1, (int) $raw['bannerDisplaySeconds']) : 5;
        $rawChannels = isset($raw['channels']) && is_array($raw['channels']) ? $raw['channels'] : $raw;

        $channels = [];
        foreach (array_values($rawChannels) as $idx => $item) {
            if (is_string($item)) {
                $url = trim($item);
                if ($url === '') {
                    continue;
                }
                $channels[] = [
                    'channelNo' => $idx + 1,
                    'title' => 'Channel ' . ($idx + 1),
                    'description' => '',
                    'url' => $url,
                    'localFallback' => '',
                ];
            } elseif (is_array($item)) {
                $url = trim((string) ($item['url'] ?? ''));
                $title = trim((string) ($item['title'] ?? ''));
                $fallback = trim((string) ($item['localFallback'] ?? ''));
                if ($url === '' && $title === '' && $fallback === '') {
                    continue;
                }
                $channels[] = [
                    'channelNo' => (int) ($item['channelNo'] ?? ($idx + 1)),
                    'title' => $title,
                    'description' => trim((string) ($item['description'] ?? '')),
                    'url' => $url,
                    'localFallback' => $fallback,
                ];
            }
            if (count($channels) >= 5) {
                break;
            }
        }

        return [
            'property' => (string) ($hotel->hotel_name ?? $hotel->name ?? ''),
            'location' => trim(($hotel->city ?? '') . (!empty($hotel->country) ? ', ' . $hotel->country : ''), ', '),
            'bannerDisplaySeconds' => $bannerDisplaySeconds,
            'channels' => $channels,
        ];
    }
}
