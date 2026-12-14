<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class BannerController extends Controller
{
    public function index()
    {
        $banners = Banner::orderBy('urutan', 'asc')->latest()->get();

        return response()->json([
            'status' => 'success',
            'data' => $banners,
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'badge' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
            'urutan' => 'nullable|integer',
            'gambar' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $imagePath = null;
        if ($request->hasFile('gambar')) {
            $imagePath = $request->file('gambar')->store('banners', 'public');
        }

        $banner = Banner::create([
            'judul' => $request->judul,
            'deskripsi' => $request->deskripsi,
            'badge' => $request->input('badge', 'INFO KOPERASI'),
            'gambar' => $imagePath,
            'is_active' => $request->boolean('is_active', true),
            'urutan' => $request->input('urutan', 0),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Banner berhasil ditambahkan',
            'data' => $banner,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $banner = Banner::findOrFail($id);

        $validator = Validator::make($request->all(), [
            'judul' => 'required|string|max:255',
            'deskripsi' => 'nullable|string',
            'badge' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
            'urutan' => 'nullable|integer',
            'gambar' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validasi gagal',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = [
            'judul' => $request->judul,
            'deskripsi' => $request->deskripsi,
            'badge' => $request->input('badge', $banner->badge),
            'is_active' => $request->boolean('is_active', $banner->is_active),
            'urutan' => $request->input('urutan', $banner->urutan),
        ];

        if ($request->hasFile('gambar')) {
            if ($banner->gambar && Storage::disk('public')->exists($banner->gambar)) {
                Storage::disk('public')->delete($banner->gambar);
            }
            $data['gambar'] = $request->file('gambar')->store('banners', 'public');
        }

        $banner->update($data);

        return response()->json([
            'status' => 'success',
            'message' => 'Banner berhasil diperbarui',
            'data' => $banner->fresh(),
        ]);
    }

    public function destroy($id)
    {
        $banner = Banner::findOrFail($id);

        if ($banner->gambar && Storage::disk('public')->exists($banner->gambar)) {
            Storage::disk('public')->delete($banner->gambar);
        }

        $banner->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Banner berhasil dihapus',
        ]);
    }
}
