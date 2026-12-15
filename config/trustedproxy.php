<?php

/*
 * Proxies DutyBoard trusts to say how a visitor really arrived.
 *
 * Only used when DutyBoard runs behind a reverse proxy, such as Nginx Proxy
 * Manager, that handles HTTPS in front of it. Requests from these addresses
 * may set X-Forwarded-Proto and X-Forwarded-For, so links and redirects use
 * https:// even though the proxy talks to DutyBoard over plain HTTP.
 *
 * Requests from any other address can't set those headers, so a visitor
 * can't pretend to be the proxy. With nothing set, no proxy is trusted,
 * which is right for an ordinary install.
 *
 * DUTYBOARD_TRUSTED_PROXIES holds IP addresses or ranges separated by
 * spaces, for example: 10.108.0.2 172.16.0.0/12. The web container reads
 * the same setting, so both agree on who the proxy is.
 */

$proxies = preg_split('/[\s,]+/', (string) env('DUTYBOARD_TRUSTED_PROXIES', ''), -1, PREG_SPLIT_NO_EMPTY);

return [

    'proxies' => $proxies === [] ? null : $proxies,

];
