<?php

namespace App\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Only what the pages get too: anything added to the model later
     * (plan, 2FA state) doesn't reach API clients by accident.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json($request->user()->only(User::PUBLIC_ATTRIBUTES));
    }
}
