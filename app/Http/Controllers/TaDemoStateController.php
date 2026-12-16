<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaDemoStateController extends Controller
{
    private const RESOURCES = ['tasks', 'reviews', 'issues'];

    public function show(Request $request, string $resource): JsonResponse
    {
        abort_unless(in_array($resource, self::RESOURCES, true), 404);

        return response()->json(['snapshot' => $request->session()->get("ta_demo.{$resource}")]);
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        abort_unless(in_array($resource, self::RESOURCES, true), 404);
        $validated = $request->validate([
            'snapshot' => ['required', 'array'],
            'snapshot.*' => ['array'],
        ]);
        abort_if(count($validated['snapshot']) > 100, 422, 'Too many prototype records.');
        $request->session()->put("ta_demo.{$resource}", $validated['snapshot']);

        return response()->json(['saved' => true]);
    }
}
