<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

class LinisAlertController extends Controller
{
    /** Manual "Run checks" for demonstrations; the same command also runs hourly via the scheduler. */
    public function run(Request $request)
    {
        Artisan::call('linis:check-alerts');
        $summary=trim(Artisan::output());
        return redirect()->route('notifications.index')
            ->with('status','LINIS alert checks completed. '.$summary.' Repeated runs never duplicate an alert.');
    }
}
