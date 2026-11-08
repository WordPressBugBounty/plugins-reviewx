<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
class ApiResponse extends Response
{
    /**
     * @return array
     */
    public function getApiData() : array
    {
        $response = $this->autoParse();
        return \is_array($response) && isset($response['data']) && \is_array($response['data']) ? $response['data'] : [];
    }
    public function statusCode()
    {
        return $this->getStatusCode();
    }
}
