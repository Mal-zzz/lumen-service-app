<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class ProfilesController extends Controller
{
    /**
     * Folder penyimpanan gambar profile.
     */
    private function imageDir()
    {
        return storage_path('uploads/image_profile');
    }

    /**
     * POST /profiles   (harus login)
     * Menambahkan atau mengupdate profile milik user yang sedang login.
     * Body (form-data): first_name, last_name, summary, image (file, opsional)
     */
    public function store(Request $request)
    {
        $input = $request->all();

        // validation
        $validationRules = [
            'first_name' => 'required|min:2',
            'last_name'  => 'required|min:2',
            'summary'    => 'required|min:10',
            'image'      => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ];

        $validator = Validator::make($input, $validationRules);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }
        // validation end

        // cek apakah profile dengan user_id terkait ada
        // kalau ada di update
        // kalau tidak ada di create
        $profile = Profile::where('user_id', Auth::user()->id)->first();

        if (!$profile) {
            $profile = new Profile;
            $profile->user_id = Auth::user()->id;
        }

        $profile->first_name = $request->input('first_name');
        $profile->last_name  = $request->input('last_name');
        $profile->summary    = $request->input('summary');

        // jika ada image yang diupload
        if ($request->hasFile('image')) {
            // menyusun nama file image
            // nama image nya terdiri dari {user_id}_{first_name}_{last_name}
            $firstName = preg_replace('/[^A-Za-z0-9_\-]/', '', str_replace(' ', '_', $request->input('first_name')));
            $lastName  = preg_replace('/[^A-Za-z0-9_\-]/', '', str_replace(' ', '_', $request->input('last_name')));

            $imageName = Auth::user()->id . '_' . $firstName . '_' . $lastName;

            $dir = $this->imageDir();
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            // hapus image yang sebelumnya (sebelum file baru disimpan,
            // supaya file baru tidak ikut terhapus jika namanya sama)
            if ($profile->image) {
                $currentImagePath = $dir . '/' . basename($profile->image);
                if (file_exists($currentImagePath)) {
                    unlink($currentImagePath);
                }
            }

            $request->file('image')->move($dir, $imageName);

            $profile->image = $imageName;
        }

        // Save profile
        $profile->save();

        return response()->json($profile, 200);
    }

    /**
     * GET /profile/{userId}
     * Menampilkan profile berdasarkan user id.
     */
    public function show($userId)
    {
        $profile = Profile::where('user_id', $userId)->first();

        if (!$profile) {
            abort(404, 'Profile not found');
        }

        return response()->json($profile, 200);
    }

    /**
     * GET /profile/image/{imageName}
     * Menampilkan image profile.
     */
    public function image($imageName)
    {
        // basename() mencegah path traversal (mis. ../../.env)
        $imagePath = $this->imageDir() . '/' . basename($imageName);

        if (file_exists($imagePath)) {
            $file = file_get_contents($imagePath);

            $mime = function_exists('mime_content_type')
                ? mime_content_type($imagePath)
                : 'image/jpeg';

            return response($file, 200)->header('Content-Type', $mime);
        }

        return response()->json([
            'message' => 'Image not found'
        ], 401);
    }
}
