<?php
// app/Http/Controllers/API/AuthController.php - Simplified

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class AuthController extends Controller
{
    /**
     * Login and get access token
     */
    public function login(Request $request)
    {
        $request->validate([
            'client_code' => 'required|string',
            'password' => 'required|string',
        ]);

        // Find client
        $user = User::where('client_code', $request->client_code)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'error' => 'Invalid credentials'
            ], 401);
        }

        if (!$user->is_active) {
            return response()->json([
                'error' => 'Client account is deactivated'
            ], 403);
        }

        // Create token
        $token = $user->createToken($user->client_name)->accessToken;

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'client' => [
                'name' => $user->client_name,
                'code' => $user->client_code
            ]
        ]);
    }

    /**
     * Get authenticated user info
     */
    public function user(Request $request)
    {
        return response()->json([
            'client' => [
                'name' => $request->user()->client_name,
                'code' => $request->user()->client_code,
                'webhook_url' => $request->user()->webhook_url
            ]
        ]);
    }
}
