<?php

namespace ReviewX\Handlers;

use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Facades\View;
class ShortcodesHandler implements InvokableContract
{
    public function __invoke()
    {
        View::output('storeadmin/shortcodes', ['title' => 'Shortcodes']);
    }
}
