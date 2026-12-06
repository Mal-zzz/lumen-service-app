<?php

namespace App\Http\Controllers;

use App\Models\Profile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ProfilesController extends Controller
{
    /**
     * GET /profile   (harus login)
     * Profile milik user yang sedang login (one to one), beserta object user.
     */
    public function show(Request $request)
    {
        $profile = Profile::with(['user' => function ($query) {
            $query->select('id', 'name', 'email');
        }])->where('user_id', $request->user()->id)->first();

        if (!$profile) {
            abort(404, 'Profile not found');
        }

        return response()->json($profile, 200);
    }

    /**
     * POST /profile   (harus login)
     * Membuat profile, atau memperbarui jika sudah ada.
     * Body (JSON): bio, phone, address
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'bio'     => 'nullable|string',
            'phone'   => 'nullable|string|max:20',
            'address' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $profile = Profile::updateOrCreate(
            ['user_id' => $request->user()->id],
            $request->only(['bio', 'phone', 'address'])
        );

        return response()->json($profile, 200);
    }
}
