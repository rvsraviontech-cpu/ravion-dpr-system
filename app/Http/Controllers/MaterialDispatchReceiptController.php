<?php

namespace App\Http\Controllers;

use App\Models\MaterialDispatch;
use App\Models\MaterialDispatchReceipt;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MaterialDispatchReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $query = MaterialDispatch::query()
            ->with(['project', 'sourceProject', 'items'])
            ->whereIn('status', [
                MaterialDispatch::STATUS_DISPATCHED,
                MaterialDispatch::STATUS_PARTIALLY_RECEIVED,
            ])
            ->orderBy('expected_delivery_date')
            ->orderBy('dispatch_date')
            ->orderBy('id');

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->integer('project_id'));
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));

            $query->where(function ($builder) use ($search) {
                $builder
                    ->where('dispatch_number', 'like', "%{$search}%")
                    ->orWhere('project_name', 'like', "%{$search}%")
                    ->orWhere('challan_number', 'like', "%{$search}%")
                    ->orWhere('vehicle_number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%");
            });
        }

        $dispatches = $query->paginate(25)->withQueryString();

        $projects = Project::query()
            ->selectable()
            ->orderBy('project_name')
            ->get(['id', 'project_code', 'project_name']);

        return view('incoming-materials.index', compact('dispatches', 'projects'));
    }

    /** Receiving happens on the Material Received form, whichever way the material came. */
    public function receive(MaterialDispatch $materialDispatch): RedirectResponse
    {
        return redirect()->route('material-received.create', ['material_dispatch_id' => $materialDispatch->id]);
    }

    /** A receipt entered before dispatches were received on the Material Received form. */
    public function show(MaterialDispatchReceipt $materialDispatchReceipt): View
    {
        $materialDispatchReceipt->load([
            'materialDispatch.project',
            'project',
            'createdBy',
            'receivedBy',
            'items.materialDispatchItem',
            'items.materialType',
            'items.brand',
            'items.unit',
        ]);

        return view('incoming-materials.show', compact('materialDispatchReceipt'));
    }
}
