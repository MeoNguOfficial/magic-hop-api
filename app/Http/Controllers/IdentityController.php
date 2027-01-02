<?php

namespace App\Http\Controllers;

use App\Exceptions\IdentityStateException;
use App\Services\IdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class IdentityController extends Controller
{
    public function update(Request $request, IdentityService $identities)
    {
        $validated = $request->validate([
            'identity_type' => 'required|string|in:cccd,cmnd,passport',
            'identity_number' => ['required', 'string', 'max:100', 'regex:/\S/u'],
            'current_password' => 'required|string',
        ]);

        if (!Hash::check($validated['current_password'], $request->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mật khẩu hiện tại không đúng.']);
        }

        try {
            $identities->save($request->user(), $validated['identity_type'], $validated['identity_number']);
        } catch (IdentityStateException $exception) {
            Log::error($exception->getMessage());

            return response()->json(['message' => 'Dịch vụ định danh tạm thời không khả dụng.'], 503);
        }

        return response()->json(['message' => 'Đã lưu thông tin định danh.']);
    }
}
