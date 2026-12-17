<?php

namespace Soranoiseki\BookGroup\Http\Controllers;

use Soranoiseki\Core\Controllers\Controller;

/**
 * Serves the bulletin page. The page is a Vue app (see Resources/js/bulletin) that talks to
 * BulletinApiController.
 */
class BulletinController extends Controller
{
    public function index()
    {
        return view('book-group::bulletin.index');
    }
}
