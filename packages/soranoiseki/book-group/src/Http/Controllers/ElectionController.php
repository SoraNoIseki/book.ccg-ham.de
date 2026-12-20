<?php

namespace Soranoiseki\BookGroup\Http\Controllers;

use Soranoiseki\Core\Controllers\Controller;

/**
 * Serves the vote counter page. The page is a Vue app (see Resources/js/election) that talks to
 * ElectionApiController.
 */
class ElectionController extends Controller
{
    public function index()
    {
        return view('book-group::election.index');
    }
}
