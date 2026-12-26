<?php

namespace App\Http\Controllers;

use App\Services\GuideModuleLibrary;
use App\Support\SystemGuide;
use Illuminate\Support\Facades\Auth;

class PanduanSistemController extends Controller
{
    public function index(SystemGuide $guide, GuideModuleLibrary $library)
    {
        return view('panduan-sistem.index', $guide->forRoles(Auth::user()->getRoleNames()->all()) + ['modules' => $library->cards(Auth::user())]);
    }
}
