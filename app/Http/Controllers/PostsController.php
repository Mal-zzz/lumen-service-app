<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

class PostsController extends Controller
{
    /**
     * Response 403 standar untuk user yang tidak punya hak akses.
     */
    private function forbidden()
    {
        return response()->json([
            'success' => false,
            'status' => 403,
            'message' => 'You are unauthorized'
        ], 403);
    }

    /**
     * Folder penyimpanan gambar post.
     */
    private function imageDir()
    {
        return storage_path('uploads/image_post');
    }

    /**
     * Hapus file gambar milik post (jika ada).
     */
    private function deleteImage(Post $post)
    {
        if ($post->image) {
            $path = $this->imageDir() . '/' . basename($post->image);
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Simpan gambar upload untuk sebuah post, gambar lama dihapus lebih dulu.
     * Nama file: post_{id}_{timestamp}.{ext}
     * Mengembalikan nama file yang tersimpan.
     */
    private function saveImage($file, Post $post)
    {
        $dir = $this->imageDir();
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $this->deleteImage($post);

        // ekstensi diambil dari isi file (bukan dari nama file kiriman client)
        $extension = $file->guessExtension() ?: 'jpg';
        $imageName = 'post_' . $post->id . '_' . time() . '.' . $extension;

        $file->move($dir, $imageName);

        return $imageName;
    }

    /**
     * Ubah satu post menjadi node XML.
     */
    private function appendPostXml(\SimpleXMLElement $parent, $post)
    {
        $parent->addChild('id', $post->id);
        $parent->addChild('title', htmlspecialchars($post->title));
        $parent->addChild('status', $post->status);
        $parent->addChild('content', htmlspecialchars($post->content));
        $parent->addChild('user_id', $post->user_id);
        $parent->addChild('created_at', $post->created_at);
        $parent->addChild('updated_at', $post->updated_at ?? '');
    }

    /**
     * MENAMPILKAN DATA (semua data dengan pagination, atau detail berdasarkan ID)
     * - admin  : semua post
     * - editor : hanya post milik user yang sedang login
     * - reader : 403 (gunakan endpoint /public/posts)
     */
    public function getPosts(Request $request, $id = null)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader === 'application/json' || $acceptHeader === 'application/xml') {

            // 1. DETAIL POST
            if ($id != null) {
                $post = Post::find($id);

                if (!$post) {
                    abort(404, 'Post not found');
                }

                // authorization
                if (Gate::denies('show-post', $post)) {
                    return $this->forbidden();
                }
                // authorization end

                if ($acceptHeader === 'application/json') {
                    return response()->json($post, 200);
                }

                $xml = new \SimpleXMLElement('<post/>');
                $this->appendPostXml($xml, $post);

                return response($xml->asXML(), 200)->header('Content-Type', 'application/xml');
            }

            // 2. SEMUA POST (pagination)

            // authorization
            if (Gate::denies('read-post')) {
                return $this->forbidden();
            }
            // authorization end

            $user = Auth::user();

            $query = Post::orderBy('id', 'DESC');
            if ($user->role !== 'admin') {
                // editor hanya melihat post miliknya sendiri
                $query->where('user_id', $user->id);
            }

            $paginator = $query->paginate(2);
            $posts = $paginator->toArray();

            if ($acceptHeader === 'application/json') {
                return response()->json([
                    'total_count' => $posts['total'],
                    'limit' => $posts['per_page'],
                    'pagination' => [
                        'next_page' => $posts['next_page_url'],
                        'current_page' => $posts['current_page']
                    ],
                    'data' => $posts['data']
                ], 200);
            }

            $xml = new \SimpleXMLElement('<posts/>');
            foreach ($paginator->items() as $item) {
                $this->appendPostXml($xml->addChild('post'), $item);
            }

            return response($xml->asXML(), 200)->header('Content-Type', 'application/xml');
        }

        return response()->json(['message' => 'Not Acceptable!'], 406);
    }

    /**
     * MENAMBAH DATA BARU (admin & editor)
     * Content-Type: application/json, atau multipart/form-data
     * jika sekalian mengupload image (field: image).
     */
    public function storePost(Request $request)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader === 'application/json' || $acceptHeader === 'application/xml') {

            $contentTypeHeader = (string) $request->header('Content-Type');
            $isJson = $contentTypeHeader === 'application/json';
            $isMultipart = strpos($contentTypeHeader, 'multipart/form-data') === 0;

            if ($isJson || $isMultipart) {

                // authorization
                if (Gate::denies('create-post')) {
                    return $this->forbidden();
                }
                // authorization end

                $input = $request->all();

                $validationRules = [
                    'title' => 'required|min:5',
                    'content' => 'required|min:10',
                    'status' => 'required|in:draft,published',
                    'user_id' => 'sometimes|exists:users,id',
                    'image' => 'nullable|image|mimes:jpg,jpeg,png|max:2048'
                ];

                $validator = Validator::make($input, $validationRules);

                if ($validator->fails()) {
                    return response()->json($validator->errors(), 400);
                }

                $user = Auth::user();

                // editor selalu membuat post atas nama dirinya sendiri,
                // admin boleh menentukan user_id (default: dirinya sendiri)
                if ($user->role !== 'admin' || empty($input['user_id'])) {
                    $input['user_id'] = $user->id;
                }

                $data = array_intersect_key($input, array_flip(['title', 'content', 'status', 'user_id']));
                $post = Post::create($data);

                // jika ada image yang diupload
                if ($request->hasFile('image')) {
                    $post->image = $this->saveImage($request->file('image'), $post);
                    $post->save();
                }

                return response()->json($post, 201);
            }

            return response()->json(['message' => 'Unsupported Media Type'], 415);
        }

        return response()->json(['message' => 'Not Acceptable!'], 406);
    }

    /**
     * MENGUBAH DATA BERDASARKAN ID
     * - admin  : semua post
     * - editor : hanya post miliknya
     */
    public function updatePost(Request $request, $id)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader === 'application/json' || $acceptHeader === 'application/xml') {

            $contentTypeHeader = $request->header('Content-Type');

            if ($contentTypeHeader === 'application/json') {
                $input = $request->all();
                $post = Post::find($id);

                if (!$post) {
                    abort(404, 'Post not found');
                }

                // authorization
                if (Gate::denies('update-post', $post)) {
                    return $this->forbidden();
                }
                // authorization end

                // validation
                $validationRules = [
                    'title' => 'required|min:5',
                    'content' => 'required|min:10',
                    'status' => 'required|in:draft,published',
                ];

                $validator = Validator::make($input, $validationRules);

                if ($validator->fails()) {
                    return response()->json($validator->errors(), 400);
                }
                // validation end

                // pemilik post tidak boleh diganti lewat update
                $post->fill(array_intersect_key($input, array_flip(['title', 'content', 'status'])));
                $post->save();

                return response()->json($post, 200);
            }

            return response()->json(['message' => 'Unsupported Media Type'], 415);
        }

        return response()->json(['message' => 'Not Acceptable!'], 406);
    }

    /**
     * MENGHAPUS DATA BERDASARKAN ID
     * - admin  : semua post
     * - editor : hanya post miliknya
     */
    public function destroyPost(Request $request, $id)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader === 'application/json' || $acceptHeader === 'application/xml') {

            $post = Post::find($id);

            if (!$post) {
                abort(404, 'Post not found');
            }

            // authorization
            if (Gate::denies('delete-post', $post)) {
                return $this->forbidden();
            }
            // authorization end

            // hapus file image milik post
            $this->deleteImage($post);

            $post->delete();

            return response()->json(['message' => 'delete successfully', 'post_id' => $id], 200);
        }

        return response()->json(['message' => 'Not Acceptable!'], 406);
    }

    /**
     * UPLOAD / GANTI IMAGE POST   (POST /posts/{id}/image)
     * Body (form-data): image (file)
     * - admin  : semua post
     * - editor : hanya post miliknya
     */
    public function uploadImage(Request $request, $id)
    {
        if ($request->header('Accept') !== 'application/json') {
            return response()->json(['message' => 'Not Acceptable!'], 406);
        }

        $post = Post::find($id);

        if (!$post) {
            abort(404, 'Post not found');
        }

        // authorization
        if (Gate::denies('update-post', $post)) {
            return $this->forbidden();
        }
        // authorization end

        $validator = Validator::make($request->all(), [
            'image' => 'required|image|mimes:jpg,jpeg,png|max:2048'
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $post->image = $this->saveImage($request->file('image'), $post);
        $post->save();

        return response()->json($post, 200);
    }
}
