<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'theme' => ['sometimes', 'in:light,dark'],
        ]);

        $request->user()->update($data);

        return response()->json($request->user());
    }
}
