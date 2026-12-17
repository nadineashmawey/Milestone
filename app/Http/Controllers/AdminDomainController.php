<?php

namespace App\Http\Controllers;

use App\Models\ApprovedEmailDomain;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDomainController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ApprovedEmailDomain::orderBy('domain')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['domain' => ['required', 'lowercase', 'max:190', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', 'unique:approved_email_domains,domain']]);
        $domain = ApprovedEmailDomain::create($data + ['is_active' => true, 'created_by' => $request->user()->id]);
        AuditLog::record($request->user(), 'email_domain.created', $domain);

        return response()->json($domain, 201);
    }

    public function update(Request $request, ApprovedEmailDomain $domain): JsonResponse
    {
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $domain->update($data);
        AuditLog::record($request->user(), 'email_domain.updated', $domain, $data);

        return response()->json($domain);
    }

    public function destroy(Request $request, ApprovedEmailDomain $domain): JsonResponse
    {
        abort_if(ApprovedEmailDomain::where('is_active', true)->count() <= 1 && $domain->is_active, 422, 'At least one approved email domain must remain active.');
        AuditLog::record($request->user(), 'email_domain.deleted', $domain, ['domain' => $domain->domain]);
        $domain->delete();

        return response()->json(null, 204);
    }
}
