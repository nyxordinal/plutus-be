<?php

namespace App\Http\Controllers;

use App\MaintenanceMode;
use Illuminate\Http\Request;

class MaintenanceController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:user', ['only' => ['update']]);
    }

    public function show()
    {
        $enabled = MaintenanceMode::enabled();
        return $this->successResponse([
            'enabled' => $enabled,
            'blocked' => $enabled && !optional(auth('user')->user())->is_admin,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        if (!auth('user')->user()->is_admin) {
            return $this->failedResponse('Forbidden', 403);
        }

        $this->validate($request, ['enabled' => 'required|boolean']);
        MaintenanceMode::set($request->boolean('enabled'));
        return $this->show();
    }
}
