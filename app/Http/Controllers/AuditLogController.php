<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        // Newest first by id: rows are only ever added, and the primary key gives
        // this order without a sort. Sorting by created_at made MySQL sort whole
        // rows, old_values and new_values included, and run out of sort memory.
        $query = AuditLog::query()
            ->select([
                'id',
                'user_id',
                'module',
                'action',
                'description',
                'created_at',
            ])
            ->with('user')
            ->latest('id');

        if ($request->filled('from_date')) {
            $query->whereDate('created_at', '>=', $request->from_date);
        }

        if ($request->filled('to_date')) {
            $query->whereDate('created_at', '<=', $request->to_date);
        }

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        if ($request->filled('module')) {
            $query->where('module', $request->module);
        }

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }

        $auditLogs = $query->paginate(25)->withQueryString();

        $users = User::orderBy('name')->get();

        $modules = AuditLog::select('module')
            ->distinct()
            ->orderBy('module')
            ->pluck('module');

        $actions = AuditLog::select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return view(
            'audit-logs.index',
            compact(
                'auditLogs',
                'users',
                'modules',
                'actions'
            )
        );
    }

    public function show(AuditLog $auditLog)
    {
        $auditLog->load('user');

        return view(
            'audit-logs.show',
            compact('auditLog')
        );
    }
}