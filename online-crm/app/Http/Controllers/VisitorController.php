<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VisitorController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::table('visitors')->join('leads', 'leads.id', '=', 'visitors.lead_id')->leftJoin('users', 'users.id', '=', 'leads.assigned_user_id')->select('visitors.*', 'leads.name', 'leads.phone', 'leads.lead_number', 'users.name as executive');
        if ($request->user()->role === 'receptionist') {
            $query->where('visitors.created_by', $request->user()->id);
        } else {
            $query->whereIn('visitors.lead_id', Lead::visibleTo($request->user())->select('id'));
        }

        return view('visitors', ['visitors' => $query->orderByDesc('visited_at')->paginate(30)]);
    }
}
