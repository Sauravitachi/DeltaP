<?php

namespace App\Services\Hr;

use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * An HR rule was not met. The message is shown to the user.
 */
class HrException extends RuntimeException
{
    public function report(): bool
    {
        return true; // expected, so keep it out of the error log
    }

    public function render(): RedirectResponse
    {
        return back()->withInput()->withErrors(['hr' => $this->getMessage()]);
    }
}
