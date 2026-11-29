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
     */
    public function storePost(Request $request)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader === 'application/json' || $acceptHeader === 'application/xml') {

            $contentTypeHeader = $request->header('Content-Type');

            if ($contentTypeHeader === 'application/json') {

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
                    'user_id' => 'sometimes|exists:users,id'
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

                $post = Post::create($input);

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

            $post->delete();

            return response()->json(['message' => 'delete successfully', 'post_id' => $id], 200);
        }

        return response()->json(['message' => 'Not Acceptable!'], 406);
    }
}
