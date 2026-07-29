<?php

namespace ReviewX\Handlers;

use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Facades\View;
class ToolsHandler implements InvokableContract
{
    public function __invoke()
    {
        View::output('storeadmin/tools', ['title' => 'Tools']);
    }
}
