<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnnouncementController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:user', ['except' => ['show']]);
    }

    private function notice()
    {
        return DB::table('announcements')->where('id', 1);
    }

    public function show()
    {
        $row = $this->notice()->where('published', true)->first();
        return $this->successResponse([
            'en' => $row->en ?? '',
            'id' => $row->id_text ?? '',
        ])->header('Cache-Control', 'no-store');
    }

    public function edit()
    {
        if (!auth('user')->user()->is_admin) {
            return $this->failedResponse('Forbidden', 403);
        }

        $row = $this->notice()->first();
        return $this->successResponse([
            'en' => $row->en,
            'id' => $row->id_text,
            'published' => (bool) $row->published,
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        if (!auth('user')->user()->is_admin) {
            return $this->failedResponse('Forbidden', 403);
        }

        $this->validate($request, [
            'published' => 'required|boolean',
            'en' => 'present|nullable|string|max:500',
            'id' => 'present|nullable|string|max:500',
        ]);
        $english = trim($request->input('en') ?? '');
        if ($request->boolean('published') && $english === '') {
            return $this->failedResponse('English text is required to publish.', 422);
        }

        $this->notice()->update([
            'en' => $english,
            'id_text' => trim($request->input('id') ?? ''),
            'published' => $request->boolean('published'),
        ]);
        return $this->edit();
    }
}
