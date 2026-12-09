<?php

namespace App\Http\Controllers;

use App\Models\ELearningKaryawan;
use App\Services\ELearning\ELearningPermissionService;
use Illuminate\Http\Request;

class ELearningKaryawanController extends Controller
{
    public function __construct(
        private readonly ELearningPermissionService $permissions
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        return app(\App\Http\Controllers\ELearning\LearningSpaceController::class)->index($request);
    }

    public function learn()
    {
        return view('on-working-page');
    }

    public function certificates()
    {
        return view('on-working-page');
    }

    public function monitoring(Request $request)
    {
        abort_unless($this->permissions->canViewMonitoring($request->user()), 403);

        return view('on-working-page');
    }

    public function assignments(Request $request)
    {
        abort_unless($this->permissions->canAccessAssignmentWorkspace($request->user()), 403);

        return view('on-working-page');
    }

    public function modules(Request $request)
    {
        abort_unless($this->permissions->canAccessModuleBank($request->user()), 403);

        return view('on-working-page');
    }

    public function courses(Request $request)
    {
        abort_unless($this->permissions->canAccessModuleBank($request->user()), 403);

        return view('on-working-page');
    }

    public function cleanup(Request $request)
    {
        abort_unless($request->user()->hasRole('superadmin'), 403);

        return view('on-working-page');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('on-working-page');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return view('on-working-page');
    }

    /**
     * Display the specified resource.
     */
    public function show(ELearningKaryawan $eLearningKaryawan)
    {
        return view('on-working-page');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(ELearningKaryawan $eLearningKaryawan)
    {
        return view('on-working-page');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, ELearningKaryawan $eLearningKaryawan)
    {
        return view('on-working-page');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(ELearningKaryawan $eLearningKaryawan)
    {
        return view('on-working-page');
    }
}
