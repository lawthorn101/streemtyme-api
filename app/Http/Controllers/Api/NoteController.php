<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Note;
use Illuminate\Http\Request;

class NoteController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'title_id' => ['sometimes', 'integer', 'exists:titles,id'],
            'episode_id' => ['sometimes', 'integer', 'exists:episodes,id'],
        ]);

        $notes = Note::query()
            ->where('profile_id', $this->activeProfile($request)->id)
            ->when(isset($data['title_id']), fn ($query) => $query->where('title_id', $data['title_id']))
            ->when(isset($data['episode_id']), fn ($query) => $query->where('episode_id', $data['episode_id']))
            ->latest()
            ->get();

        return response()->json($notes);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title_id' => ['nullable', 'integer', 'exists:titles,id'],
            'episode_id' => ['nullable', 'integer', 'exists:episodes,id'],
            'body' => ['required', 'string'],
        ]);

        $note = $this->activeProfile($request)->notes()->create($data);

        return response()->json($note, 201);
    }

    public function show(Request $request, Note $note)
    {
        $this->authorizeOwnership($request, $note);

        return response()->json($note);
    }

    public function update(Request $request, Note $note)
    {
        $this->authorizeOwnership($request, $note);

        $data = $request->validate([
            'body' => ['required', 'string'],
        ]);

        $note->update($data);

        return response()->json($note);
    }

    public function destroy(Request $request, Note $note)
    {
        $this->authorizeOwnership($request, $note);

        $note->delete();

        return response()->json(status: 204);
    }

    protected function authorizeOwnership(Request $request, Note $note): void
    {
        abort_unless($note->profile_id === $this->activeProfile($request)->id, 403, 'This note does not belong to the active profile.');
    }
}
