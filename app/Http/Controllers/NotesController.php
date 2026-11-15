<?php

namespace App\Http\Controllers;

use App\Models\Note;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotesController extends Controller
{
    // GET /notes dan GET /notes/{id}
    public function getNotes(Request $request, $id = null)
    {
        $userId = Auth::id();

        if ($id) {
            $note = Note::where('id', $id)->where('user_id', $userId)->first();

            if (!$note) {
                return response()->json(['message' => 'Note tidak ditemukan'], 404);
            }

            return response()->json($note, 200);
        }

        $notes = Note::where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->paginate(2)
            ->toArray();

        return response()->json([
            'total_count' => $notes['total'],
            'limit' => $notes['per_page'],
            'pagination' => [
                'next_page' => $notes['next_page_url'],
                'current_page' => $notes['current_page'],
            ],
            'data' => $notes['data'],
        ], 200);
    }

    // POST /notes
    public function storeNote(Request $request)
    {
        $this->validate($request, [
            'title' => 'required|string|max:100',
            'content' => 'required|string',
        ]);

        $note = Note::create([
            'user_id' => Auth::id(),
            'title' => $request->input('title'),
            'content' => $request->input('content'),
        ]);

        return response()->json($note, 201);
    }

    // PUT /notes/{id}
    public function updateNote(Request $request, $id)
    {
        $note = Note::where('id', $id)->where('user_id', Auth::id())->first();

        if (!$note) {
            return response()->json(['message' => 'Note tidak ditemukan'], 404);
        }

        $this->validate($request, [
            'title' => 'required|string|max:100',
            'content' => 'required|string',
        ]);

        $note->title = $request->input('title');
        $note->content = $request->input('content');
        $note->save();

        return response()->json($note, 200);
    }

    // DELETE /notes/{id}
    public function destroyNote($id)
    {
        $note = Note::where('id', $id)->where('user_id', Auth::id())->first();

        if (!$note) {
            return response()->json(['message' => 'Note tidak ditemukan'], 404);
        }

        $note->delete();

        return response()->json(['message' => 'Note berhasil dihapus'], 200);
    }
}