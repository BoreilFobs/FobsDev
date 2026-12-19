<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class HomeController extends Controller
{
    // French at /, English at /en; the head script sends a first-time visitor to their device's language.
    public function index(Request $request)
    {
        $lang = $request->is('en') ? 'en' : 'fr';
        app()->setLocale($lang);

        return view('welcome', ['lang' => $lang, 't' => trans('home')]);
    }
}
