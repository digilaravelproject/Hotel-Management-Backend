<?php

namespace App\Http\Controllers\HotelAdmin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Helpers\ImageHelper;
use File;

class ProfileController extends Controller
{
    /**
     * Show the update profile form
     */
    public function showProfileForm()
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();
        return view('hotel_admin.profile', compact('hotelAdmin'));
    }

    /**
     * Update the profile details
     */
    public function updateProfile(Request $request)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();

        $request->validate([
            'owner_name' => 'required|string|max:255',
            'email' => 'required|email|unique:hotel_admins,email,' . $hotelAdmin->id,
            'phone' => 'required|string|max:20',
            'password' => 'nullable|string|min:6|confirmed',
        ]);

        $data = [
            'owner_name' => $request->owner_name,
            'email' => $request->email,
            'phone' => $request->phone,
        ];

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        // Handle background video upload (.mp4 / .webm / HLS .zip) or direct URL
        if ($request->hasFile('background_video_file')) {
            $videoFile = $request->file('background_video_file');
            $ext = strtolower($videoFile->getClientOriginalExtension());
            $relDir = 'tv-media/hotel_' . $hotelAdmin->id;
            $absDir = public_path($relDir);

            if (\Illuminate\Support\Facades\File::exists($absDir)) {
                \Illuminate\Support\Facades\File::deleteDirectory($absDir);
            }
            \Illuminate\Support\Facades\File::makeDirectory($absDir, 0755, true);

            if ($ext === 'zip') {
                $zip = new \ZipArchive();
                if ($zip->open($videoFile->getRealPath()) === true) {
                    $allowedExts = ['m3u8', 'ts', 'm4s', 'mp4', 'vtt'];
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = str_replace('\\', '/', $zip->getNameIndex($i));
                        if (str_contains($entryName, '..') || str_starts_with($entryName, '/')) {
                            $zip->close();
                            return back()->withErrors(['background_video_file' => 'Invalid file path inside ZIP archive.']);
                        }
                        if (str_ends_with($entryName, '/')) {
                            continue;
                        }
                        $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                        if (!in_array($entryExt, $allowedExts, true)) {
                            $zip->close();
                            return back()->withErrors(['background_video_file' => "Unsupported file type (.{$entryExt}) inside HLS ZIP. Only .m3u8, .ts, .m4s, .mp4 allowed."]);
                        }
                    }
                    $zip->extractTo($absDir);
                    $zip->close();
                    $m3u8 = \Illuminate\Support\Facades\File::exists($absDir . '/master.m3u8')
                        ? $relDir . '/master.m3u8'
                        : null;
                    if (!$m3u8) {
                        foreach (\Illuminate\Support\Facades\File::allFiles($absDir) as $f) {
                            if (strtolower($f->getExtension()) === 'm3u8') {
                                $m3u8 = $relDir . '/' . ltrim(str_replace('\\', '/', $f->getRelativePathname()), '/');
                                break;
                            }
                        }
                    }
                    if ($m3u8) {
                        $data['background_video'] = $m3u8;
                    }
                }
            } else {
                $fileName = 'bg_' . time() . '.' . $ext;
                $videoFile->move($absDir, $fileName);
                $data['background_video'] = $relDir . '/' . $fileName;
            }
        } elseif ($request->filled('background_video_url')) {
            $data['background_video'] = trim($request->input('background_video_url'));
        }

        $hotelAdmin->update($data);

        return back()->with('success', 'Profile updated successfully!');
    }

    /**
     * Show the update hotel info form
     */
    public function showHotelInfoForm()
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();
        return view('hotel_admin.hotel_info', compact('hotelAdmin'));
    }

    /**
     * Update the hotel details
     */
    public function updateHotelInfo(Request $request)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();

        $request->validate([
            'hotel_name' => 'required|string|max:255',
            'hotel_location' => 'required|string|max:255',
            'city' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'reception_contact' => 'nullable|string|max:255',
            'dining_contact' => 'nullable|string|max:255',
            'medical_contact' => 'nullable|string|max:255',
            'emergency_email' => 'nullable|email|max:255',
            'hotel_amenities' => 'nullable|array',
            'hotel_amenities.*' => 'nullable|string|max:255',
            'hotel_logo' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:5120',
            'hotel_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:10240',
            'slider_images' => 'nullable|array|max:10',
            'slider_images.*' => 'image|mimes:jpeg,png,jpg,webp|max:10240',
            'background_video_url' => ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/|tv-media\/)/i'],
            'background_video_file' => 'nullable|file|mimes:mp4,webm,zip|max:204800',
            'hotel_gallery_images' => 'nullable|array|max:20',
            'hotel_gallery_images.*' => 'image|mimes:jpeg,png,jpg,webp|max:10240',
        ]);

        $emergencyContacts = [
            'reception' => $request->input('reception_contact') ?? ('Ext. 0 / ' . $hotelAdmin->phone),
            'dining' => $request->input('dining_contact') ?? 'Ext. 102 (24x7 Available)',
            'medical_sos' => $request->input('medical_contact') ?? 'Ext. 999 (Emergency Desk)',
            'email' => $request->input('emergency_email') ?? $hotelAdmin->email,
        ];

        // Filter empty amenity items if any
        $amenities = array_values(array_filter($request->input('hotel_amenities', []), function($item) {
            return !empty(trim($item));
        }));

        $data = [
            'hotel_name' => $request->hotel_name,
            'hotel_location' => $request->hotel_location,
            'city' => $request->city,
            'description' => $request->description,
            'emergency_contacts' => $emergencyContacts,
            'hotel_amenities' => $amenities,
        ];

        // Handle logo replacement with WebP conversion
        if ($request->hasFile('hotel_logo')) {
            if ($hotelAdmin->hotel_logo) {
                ImageHelper::deleteFile($hotelAdmin->hotel_logo);
            }
            $data['hotel_logo'] = ImageHelper::compressAndConvertToWebp(
                $request->file('hotel_logo'),
                'uploads/hotel_logos',
                500,
                'logo',
                1200
            );
        }

        // Handle cover image replacement with WebP conversion
        if ($request->hasFile('hotel_image')) {
            if ($hotelAdmin->hotel_image) {
                ImageHelper::deleteFile($hotelAdmin->hotel_image);
            }
            $data['hotel_image'] = ImageHelper::compressAndConvertToWebp(
                $request->file('hotel_image'),
                'uploads/hotel_images',
                1000,
                'cover',
                2560
            );
        }

        // Handle slider uploads with WebP conversion
        if ($request->hasFile('slider_images')) {
            $existingSliders = $hotelAdmin->slider_images ?? [];
            
            // Check limit
            if (count($existingSliders) + count($request->file('slider_images')) > 10) {
                return back()->withErrors(['slider_images' => 'Maximum limit of 10 slider images reached.'])->withInput();
            }

            foreach ($request->file('slider_images') as $file) {
                $savedSlider = ImageHelper::compressAndConvertToWebp(
                    $file,
                    'uploads/hotel_sliders',
                    800,
                    'slider',
                    2560
                );
                $existingSliders[] = $savedSlider;
            }
            
            $data['slider_images'] = $existingSliders;
        }

        // Handle hotel gallery images upload with WebP conversion
        if ($request->hasFile('hotel_gallery_images')) {
            $existingGallery = $hotelAdmin->hotel_gallery_images ?? [];
            
            if (count($existingGallery) + count($request->file('hotel_gallery_images')) > 20) {
                return back()->withErrors(['hotel_gallery_images' => 'Maximum limit of 20 hotel gallery images reached.'])->withInput();
            }

            foreach ($request->file('hotel_gallery_images') as $file) {
                $savedGallery = ImageHelper::compressAndConvertToWebp(
                    $file,
                    'uploads/hotel_gallery',
                    800,
                    'gallery',
                    2560
                );
                $existingGallery[] = $savedGallery;
            }
            
            $data['hotel_gallery_images'] = $existingGallery;
        }

        // Handle background video upload (.mp4 / .webm / HLS .zip) or direct URL
        if ($request->hasFile('background_video_file')) {
            $videoFile = $request->file('background_video_file');
            $ext = strtolower($videoFile->getClientOriginalExtension());
            $relDir = 'tv-media/hotel_' . $hotelAdmin->id;
            $absDir = public_path($relDir);

            if (\Illuminate\Support\Facades\File::exists($absDir)) {
                \Illuminate\Support\Facades\File::deleteDirectory($absDir);
            }
            \Illuminate\Support\Facades\File::makeDirectory($absDir, 0755, true);

            if ($ext === 'zip') {
                $zip = new \ZipArchive();
                if ($zip->open($videoFile->getRealPath()) === true) {
                    $allowedExts = ['m3u8', 'ts', 'm4s', 'mp4', 'vtt'];
                    for ($i = 0; $i < $zip->numFiles; $i++) {
                        $entryName = str_replace('\\', '/', $zip->getNameIndex($i));
                        if (str_contains($entryName, '..') || str_starts_with($entryName, '/')) {
                            $zip->close();
                            return back()->withErrors(['background_video_file' => 'Invalid file path inside ZIP archive.']);
                        }
                        if (str_ends_with($entryName, '/')) {
                            continue;
                        }
                        $entryExt = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                        if (!in_array($entryExt, $allowedExts, true)) {
                            $zip->close();
                            return back()->withErrors(['background_video_file' => "Unsupported file type (.{$entryExt}) inside HLS ZIP. Only .m3u8, .ts, .m4s, .mp4 allowed."]);
                        }
                    }
                    $zip->extractTo($absDir);
                    $zip->close();
                    $m3u8 = \Illuminate\Support\Facades\File::exists($absDir . '/master.m3u8')
                        ? $relDir . '/master.m3u8'
                        : null;
                    if (!$m3u8) {
                        foreach (\Illuminate\Support\Facades\File::allFiles($absDir) as $f) {
                            if (strtolower($f->getExtension()) === 'm3u8') {
                                $m3u8 = $relDir . '/' . ltrim(str_replace('\\', '/', $f->getRelativePathname()), '/');
                                break;
                            }
                        }
                    }
                    if ($m3u8) {
                        $data['background_video'] = $m3u8;
                    }
                }
            } else {
                $fileName = 'bg_' . time() . '.' . $ext;
                $videoFile->move($absDir, $fileName);
                $data['background_video'] = $relDir . '/' . $fileName;
            }
        } elseif ($request->filled('background_video_url')) {
            $data['background_video'] = trim($request->input('background_video_url'));
        }

        $hotelAdmin->update($data);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Hotel information updated & synced to TVs in real-time!'
            ]);
        }

        return back()->with('success', 'Hotel information updated successfully!');
    }

    /**
     * Delete an individual slider image
     */
    public function deleteSliderImage(Request $request)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();
        
        $request->validate([
            'image_path' => 'required|string',
        ]);

        $imagePath = $request->image_path;
        $sliders = $hotelAdmin->slider_images ?? [];

        if (($key = array_search($imagePath, $sliders)) !== false) {
            // Delete file from disk safely
            ImageHelper::deleteFile($imagePath);

            // Remove from array and reindex
            unset($sliders[$key]);
            $sliders = array_values($sliders);

            $hotelAdmin->update(['slider_images' => $sliders]);

            if ($request->ajax()) {
                return response()->json(['success' => true]);
            }

            return back()->with('success', 'Slider image removed successfully.');
        }

        if ($request->ajax()) {
            return response()->json(['success' => false, 'message' => 'Image not found.'], 404);
        }

        return back()->with('error', 'Slider image not found.');
    }

    /**
     * Delete the hotel's background video and purge local /tv-media/ files
     */
    public function deleteBackgroundVideo(Request $request)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();
        $absDir = public_path('tv-media/hotel_' . $hotelAdmin->id);

        if (\Illuminate\Support\Facades\File::exists($absDir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($absDir);
        }

        $hotelAdmin->update(['background_video' => null]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Background video removed & synced to TVs!']);
        }

        return back()->with('success', 'Background video removed successfully.');
    }

    /**
     * Delete an individual gallery image
     */
    public function deleteGalleryImage(Request $request)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();
        
        $request->validate([
            'image_path' => 'required|string',
        ]);

        $imagePath = $request->image_path;
        $gallery = $hotelAdmin->hotel_gallery_images ?? [];

        foreach ($gallery as $key => $item) {
            $path = is_array($item) ? ($item['image'] ?? '') : $item;
            if ($path === $imagePath) {
                ImageHelper::deleteFile($path);
                unset($gallery[$key]);
                $gallery = array_values($gallery);
                $hotelAdmin->update(['hotel_gallery_images' => $gallery]);

                if ($request->ajax()) {
                    return response()->json(['success' => true]);
                }

                return back()->with('success', 'Hotel gallery item removed successfully.');
            }
        }

        if ($request->ajax()) {
            return response()->json(['success' => false, 'message' => 'Image not found.'], 404);
        }

        return back()->with('error', 'Gallery image not found.');
    }

    /**
     * Store a single structured hotel info media / gallery item
     */
    public function storeGalleryItem(Request $request)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:250',
            'features' => 'nullable|array|max:4',
            'features.*' => 'nullable|string|max:100',
            'image' => 'required|image|mimes:jpeg,jpg,png,webp,svg|max:5120',
        ], [
            'description.max' => 'Description payload cannot exceed 250 characters.',
            'features.max' => 'You can specify a maximum of 4 features.',
            'image.required' => 'Please upload a 16:9 image for this hotel media item.',
            'image.max' => 'The image file size must not exceed 5MB.',
        ]);

        $imagePath = ImageHelper::compressAndConvertToWebp(
            $request->file('image'),
            'uploads/hotel_gallery',
            800,
            'gallery',
            1920
        );

        $features = [];
        if ($request->has('features') && is_array($request->features)) {
            $features = array_values(array_filter($request->features, function($f) {
                return !empty(trim($f));
            }));
            $features = array_slice($features, 0, 4);
        }

        $gallery = $hotelAdmin->hotel_gallery_images ?? [];
        if (count($gallery) >= 20) {
            return back()->with('error', 'Maximum limit of 20 gallery items reached.');
        }

        $newItem = [
            'id' => 'gal_' . uniqid(),
            'title' => $request->title,
            'description' => $request->description,
            'features' => $features,
            'image' => $imagePath,
            'created_at' => now()->toIso8601String(),
        ];

        $gallery[] = $newItem;
        $hotelAdmin->update(['hotel_gallery_images' => $gallery]);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => 'Hotel media item saved & synced to TVs in real-time!'
            ]);
        }

        return back()->with('success', 'Hotel media item added successfully!');
    }

    /**
     * Helper to match a gallery item by any ID representation
     */
    private function matchGalleryItem($item, $key, $targetId): bool
    {
        $targetId = (string) $targetId;
        $cleanTargetId = str_starts_with($targetId, 'gal_') ? substr($targetId, 4) : $targetId;

        // 1. Direct index match (e.g. 0, "0", "gal_0")
        if ((string)$key === $targetId || (string)$key === $cleanTargetId || ('gal_' . $key) === $targetId) {
            return true;
        }

        $imagePath = is_array($item) ? ($item['image'] ?? '') : (string) $item;
        $itemId = is_array($item) ? ($item['id'] ?? '') : '';

        // 2. Stored ID match
        if (!empty($itemId)) {
            if ($itemId === $targetId || $itemId === $cleanTargetId || ('gal_' . $itemId) === $targetId) {
                return true;
            }
        }

        // 3. MD5 hash match
        if (!empty($imagePath)) {
            $hash = md5($imagePath);
            if ($hash === $targetId || $hash === $cleanTargetId || ('gal_' . $hash) === $targetId) {
                return true;
            }
            if ($imagePath === $targetId || $imagePath === $cleanTargetId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Update a single structured hotel info media / gallery item
     */
    public function updateGalleryItem(Request $request, $id)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:250',
            'features' => 'nullable|array|max:4',
            'features.*' => 'nullable|string|max:100',
            'image' => 'nullable|image|mimes:jpeg,jpg,png,webp,svg|max:5120',
        ], [
            'description.max' => 'Description payload cannot exceed 250 characters.',
            'features.max' => 'You can specify a maximum of 4 features.',
            'image.max' => 'The image file size must not exceed 5MB.',
        ]);

        $gallery = $hotelAdmin->hotel_gallery_images ?? [];
        $found = false;

        $features = [];
        if ($request->has('features') && is_array($request->features)) {
            $features = array_values(array_filter($request->features, function($f) {
                return !empty(trim($f));
            }));
            $features = array_slice($features, 0, 4);
        }

        foreach ($gallery as $key => $item) {
            if ($this->matchGalleryItem($item, $key, $id)) {
                $oldImagePath = is_array($item) ? ($item['image'] ?? '') : $item;
                $newImagePath = $oldImagePath;

                if ($request->hasFile('image')) {
                    if ($oldImagePath) {
                        ImageHelper::deleteFile($oldImagePath);
                    }
                    $newImagePath = ImageHelper::compressAndConvertToWebp(
                        $request->file('image'),
                        'uploads/hotel_gallery',
                        800,
                        'gallery',
                        1920
                    );
                }

                $gallery[$key] = [
                    'id' => is_array($item) && !empty($item['id']) ? $item['id'] : ('gal_' . uniqid()),
                    'title' => $request->title,
                    'description' => $request->description,
                    'features' => $features,
                    'image' => $newImagePath,
                    'created_at' => is_array($item) && isset($item['created_at']) ? $item['created_at'] : now()->toIso8601String(),
                ];
                $found = true;
                break;
            }
        }

        if ($found) {
            $hotelAdmin->update(['hotel_gallery_images' => array_values($gallery)]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Hotel media item updated & synced to TVs in real-time!'
                ]);
            }

            return back()->with('success', 'Hotel media item updated successfully!');
        }

        return back()->with('error', 'Hotel media item not found.');
    }

    /**
     * Delete a single structured hotel info media / gallery item by ID
     */
    public function deleteGalleryItem(Request $request, $id)
    {
        $hotelAdmin = Auth::guard('hotel_admin')->user();
        $gallery = $hotelAdmin->hotel_gallery_images ?? [];
        $found = false;

        foreach ($gallery as $key => $item) {
            if ($this->matchGalleryItem($item, $key, $id)) {
                $imagePath = is_array($item) ? ($item['image'] ?? '') : $item;
                if ($imagePath) {
                    ImageHelper::deleteFile($imagePath);
                }
                unset($gallery[$key]);
                $found = true;
                break;
            }
        }

        if ($found) {
            $hotelAdmin->update(['hotel_gallery_images' => array_values($gallery)]);

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'status' => 'success',
                    'message' => 'Hotel media item deleted & synced to TVs in real-time!'
                ]);
            }

            return back()->with('success', 'Hotel media item deleted successfully.');
        }

        return back()->with('error', 'Hotel media item not found.');
    }
}
