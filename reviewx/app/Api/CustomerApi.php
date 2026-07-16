<?php

namespace ReviewX\Api;

use ReviewX\Apiz\Http\Response;
use Exception;
class CustomerApi extends \ReviewX\Api\BaseApi
{
    /**
     * @param array $data
     * @return Response
     * @throws Exception
     */
    public function getSelectableCustomers(array $data) : Response
    {
        if (!empty($data['search'])) {
            return $this->get('customer/selectable?search=' . \urlencode($data['search']));
        }
        return $this->get('customer/selectable');
    }
}
