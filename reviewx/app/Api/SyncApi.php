<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
/** ReviewX Cloud API v2 — bulk data sync. */
class SyncApi extends \ReviewX\Api\BaseApi
{
    protected array $config = ['http_errors' => \false, 'timeout' => 600.0, 'connect_timeout' => 15.0];
    /** One chunk of the export file with the manifest fields. */
    public function upload(string $chunkPath, array $fields) : Response
    {
        return $this->v2()->withFormData($fields)->withFile('file', $chunkPath, \basename($chunkPath))->post('sync/upload');
    }
    /** Pull transport: the file is published on this site; the cloud downloads it. */
    public function finished(array $manifestFields, string $resourceUrl) : Response
    {
        return $this->v2()->withJson($manifestFields + ['resource_url' => $resourceUrl])->post('sync/finished');
    }
    /** Live changes of one WordPress request. @param array<int, array> $events */
    public function events(array $events) : Response
    {
        return $this->v2()->withJson(['events' => $events])->post('sync/events');
    }
    public function status(string $postType = 'product', ?string $runId = null) : Response
    {
        $q = ['post_type' => $postType];
        if ($runId) {
            $q['run_id'] = $runId;
        }
        return $this->v2()->get('sync/status?' . \http_build_query($q));
    }
}
