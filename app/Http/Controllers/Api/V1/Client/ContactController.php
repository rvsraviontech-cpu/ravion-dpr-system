<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ClientControl\ClientProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContactController extends Controller
{
    public function index(Request $request, Project $project, ClientProjectAccess $access)
    {
        $client = $request->user('client_mobile');
        abort_unless($client, 401);
        $access->assertAllowed($client, (int) $project->id);

        $contacts = DB::table('client_support_contacts as c')->join('client_support_contact_roles as d','d.id','=','c.role_id')->where('c.project_id',$project->id)->where('c.is_active',true)->where('c.is_client_visible',true)->where('d.is_active',true)->orderBy('c.sort_order')->orderBy('c.id')->select('d.name as designation')->selectRaw('CASE WHEN c.show_name THEN c.name END as name, CASE WHEN c.show_phone THEN c.phone END as phone, CASE WHEN c.show_email THEN c.email END as email, CASE WHEN c.show_availability THEN c.availability END as availability')->get();

        return response()->json([
            'success' => true,
            'message' => 'Project contacts retrieved.',
            'data' => [
                'project_id' => (int) $project->id,
                'contacts' => $contacts,
            ],
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
