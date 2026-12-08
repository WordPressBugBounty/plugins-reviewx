<?php

namespace ReviewX\Rest\Controllers;

\defined('ABSPATH') || exit;
use ReviewX\Utilities\Helper;
use ReviewX\Utilities\SiteMove;
use ReviewX\WPDrill\Contracts\InvokableContract;
use ReviewX\WPDrill\Response;
/**
 * The two choices a site that moved to another domain offers its administrator
 * (see SiteMove). Administrators only, never a cloud token.
 */
class SiteMoveController implements InvokableContract
{
    public function __invoke()
    {
    }
    /** POST /site/moved/resync: start over on this domain with a new cloud site and key. */
    public function resync($request)
    {
        if (!\current_user_can('manage_options')) {
            return Helper::rvxApi(['reason' => 'forbidden'])->fails(\__('Only administrators can resync ReviewX.', 'reviewx'), Response::HTTP_FORBIDDEN);
        }
        $state = SiteMove::state();
        $typed = SiteMove::normalizeHost((string) $request->get_param('confirm_domain'));
        if (!$request->get_param('consent') || $state === null || $typed !== $state['to']) {
            return Helper::rvxApi(['reason' => 'consent_required'])->fails(\__('Please confirm that you read the warning and type this site\'s domain.', 'reviewx'), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $result = SiteMove::relocate();
        if (!$result['ok']) {
            return Helper::rvxApi(['reason' => $result['reason'] ?? 'failed'])->fails($result['message'], (int) ($result['status'] ?? 500));
        }
        return Helper::rvxApi(['resynced' => \true])->success($result['message'], Response::HTTP_OK);
    }
    /** POST /site/moved/disconnect: a staging copy forgets the copied credentials (local only). */
    public function disconnect($request)
    {
        if (!\current_user_can('manage_options')) {
            return Helper::rvxApi(['reason' => 'forbidden'])->fails(\__('Only administrators can disconnect ReviewX.', 'reviewx'), Response::HTTP_FORBIDDEN);
        }
        if (!SiteMove::isMoved()) {
            return Helper::rvxApi(['reason' => 'not_moved'])->fails(\__('This site is on its connected domain.', 'reviewx'), Response::HTTP_CONFLICT);
        }
        SiteMove::disconnectCopy();
        return Helper::rvxApi(['disconnected' => \true])->success(\__('This copy is disconnected. Connect it to a ReviewX account to use ReviewX here.', 'reviewx'), Response::HTTP_OK);
    }
}
