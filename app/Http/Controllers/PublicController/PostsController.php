<?php

namespace App\Http\Controllers\PublicController;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Endpoint untuk public user / reader (tidak perlu login).
 * Hanya post berstatus "published" yang ditampilkan.
 */
class PostsController extends Controller
{
    /**
     * GET /public/posts
     */
    public function index(Request $request)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader !== 'application/json' && $acceptHeader !== 'application/xml') {
            return response()->json(['message' => 'Not Acceptable!'], 406);
        }

        $paginator = Post::with(['user' => function ($query) {
            // id wajib disertakan karena merupakan foreign key
            $query->select('id', 'name');
        }])->where('status', 'published')->orderBy('id', 'DESC')->paginate(10);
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
            $node = $xml->addChild('post');
            $node->addChild('id', $item->id);
            $node->addChild('title', htmlspecialchars($item->title));
            $node->addChild('status', $item->status);
            $node->addChild('content', htmlspecialchars($item->content));
            $node->addChild('user_id', $item->user_id);
            $node->addChild('author', htmlspecialchars($item->user->name ?? ''));
            $node->addChild('created_at', $item->created_at);
            $node->addChild('updated_at', $item->updated_at ?? '');
        }

        return response($xml->asXML(), 200)->header('Content-Type', 'application/xml');
    }

    /**
     * GET /public/post/{postID}
     */
    public function show(Request $request, $id)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader !== 'application/json' && $acceptHeader !== 'application/xml') {
            return response()->json(['message' => 'Not Acceptable!'], 406);
        }

        $post = Post::with(['user' => function ($query) {
            // id wajib disertakan karena merupakan foreign key
            // id dan name adalah field di table users
            $query->select('id', 'name');
        }])->where('id', $id)->where('status', 'published')->first();

        if (!$post) {
            abort(404, 'Post not found');
        }

        if ($acceptHeader === 'application/json') {
            return response()->json($post, 200);
        }

        $xml = new \SimpleXMLElement('<post/>');
        $xml->addChild('id', $post->id);
        $xml->addChild('title', htmlspecialchars($post->title));
        $xml->addChild('status', $post->status);
        $xml->addChild('content', htmlspecialchars($post->content));
        $xml->addChild('user_id', $post->user_id);
        $xml->addChild('author', htmlspecialchars($post->user->name ?? ''));
        $xml->addChild('created_at', $post->created_at);
        $xml->addChild('updated_at', $post->updated_at ?? '');

        return response($xml->asXML(), 200)->header('Content-Type', 'application/xml');
    }

    /**
     * POST /public/posts
     * Reader memberikan comment pada post tertentu.
     * Body (JSON): post_id, name, comment
     */
    public function create(Request $request)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader !== 'application/json' && $acceptHeader !== 'application/xml') {
            return response()->json(['message' => 'Not Acceptable!'], 406);
        }

        if ($request->header('Content-Type') !== 'application/json') {
            return response()->json(['message' => 'Unsupported Media Type'], 415);
        }

        $input = $request->all();

        $validator = Validator::make($input, [
            'post_id' => 'required|exists:posts,id',
            'name' => 'required|min:3',
            'comment' => 'required|min:3',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        // hanya post yang published yang boleh dikomentari
        $post = Post::where('id', $input['post_id'])->where('status', 'published')->first();

        if (!$post) {
            abort(404, 'Post not found');
        }

        $comment = Comment::create($input);

        return response()->json($comment, 201);
    }

    /**
     * GET /public/posts/{id}/comments
     * Daftar komentar pada sebuah post, setiap komentar memuat object user.
     */
    public function comments(Request $request, $id)
    {
        $acceptHeader = $request->header('Accept');

        if ($acceptHeader !== 'application/json') {
            return response()->json(['message' => 'Not Acceptable!'], 406);
        }

        $post = Post::where('id', $id)->where('status', 'published')->first();

        if (!$post) {
            abort(404, 'Post not found');
        }

        $comments = Comment::with(['user' => function ($query) {
            $query->select('id', 'name');
        }])->where('post_id', $id)->orderBy('id', 'DESC')->get();

        return response()->json([
            'post_id' => $post->id,
            'total_count' => $comments->count(),
            'data' => $comments
        ], 200);
    }

    /**
     * GET /public/post/image/{imageName}
     * Menampilkan image post. Hanya image milik post berstatus "published".
     */
    public function image($imageName)
    {
        // basename() mencegah path traversal (mis. ../../.env)
        $imageName = basename($imageName);
        $imagePath = storage_path('uploads/image_post') . '/' . $imageName;

        $isPublished = Post::where('image', $imageName)->where('status', 'published')->exists();

        if ($isPublished && file_exists($imagePath)) {
            $mime = function_exists('mime_content_type')
                ? mime_content_type($imagePath)
                : 'image/jpeg';

            return response(file_get_contents($imagePath), 200)->header('Content-Type', $mime);
        }

        return response()->json(['message' => 'Image not found'], 404);
    }
}
