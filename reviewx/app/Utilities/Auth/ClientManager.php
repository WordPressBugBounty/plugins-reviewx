<?php

namespace ReviewX\Utilities\Auth;

\defined("ABSPATH") || exit;
class ClientManager
{
    protected ?object $site = null;
    public function __construct(?object $site)
    {
        $this->set($site);
    }
    public function set(?object $client)
    {
        // dd($client);
        $this->site = $client;
    }
    public function has() : bool
    {
        return $this->site !== null;
    }
    public function site() : ?object
    {
        return $this->site;
    }
    public function getUid() : string
    {
        if ($this->has()) {
            return (string) ($this->site->uid ?? '');
        }
        return '';
    }
    public function getSiteId() : int
    {
        if ($this->has()) {
            return (int) ($this->site->site_id ?? 0);
        }
        return 0;
    }
    public function getName() : string
    {
        if ($this->has()) {
            return (string) ($this->site->name ?? '');
        }
        return '';
    }
    public function getDomain() : string
    {
        if ($this->has()) {
            return (string) ($this->site->domain ?? '');
        }
        return '';
    }
    public function getUrl() : string
    {
        if ($this->has()) {
            return (string) ($this->site->url ?? '');
        }
        return '';
    }
    public function getLocale() : string
    {
        if ($this->has()) {
            return (string) ($this->site->locale ?? '');
        }
        return '';
    }
    public function getEmail() : string
    {
        if ($this->has()) {
            return (string) ($this->site->email ?? '');
        }
        return '';
    }
    public function getSecret() : string
    {
        if ($this->has()) {
            return (string) ($this->site->secret ?? '');
        }
        return '';
    }
    public function getSync() : bool
    {
        if ($this->has()) {
            // A site that moved to another domain is paused until the admin resyncs it:
            // the storefront falls back to WooCommerce reviews and nothing is synced.
            return (bool) ($this->site->is_saas_sync ?? \false) && !\ReviewX\Utilities\SiteMove::isMoved();
        }
        return \false;
    }
    /** The stored flag, whether or not the site has moved. */
    public function getSyncFlag() : bool
    {
        return $this->has() && (bool) ($this->site->is_saas_sync ?? \false);
    }
}
