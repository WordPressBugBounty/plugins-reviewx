<?php

namespace ReviewX\Handlers;

\defined('ABSPATH') || exit;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Facades\View;
class QuestionsHandler implements InvokableContract
{
    public function __invoke()
    {
        View::output('storeadmin/questions', ['title' => 'Questions']);
    }
}
