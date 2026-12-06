<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CommentsController extends Controller
{
    /**
     * POST /posts/{id}/comments   (harus login)
     * User memberikan komentar pada salah satu post.
     * Body (JSON): comment
     */
    public function store(Request $request, $id)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'comment' => 'required|min:3',
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 400);
        }

        $post = Post::where('id', $id)->where('status', 'published')->first();

        if (!$post) {
            abort(404, 'Post not found');
        }

        $comment = Comment::create([
            'post_id' => $post->id,
            'user_id' => $user->id,
            'name'    => $user->name, // kolom name sudah ada di tabel comments
            'comment' => $request->input('comment'),
        ]);

        $comment->load(['user' => function ($query) {
            $query->select('id', 'name');
        }]);

        return response()->json($comment, 201);
    }
}
