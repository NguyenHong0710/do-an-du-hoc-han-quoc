<?php
return [
    // Off unless deployed behind the dedicated loopback-only HP proxy.
    'trust_loopback_proxy' => (bool) env('HP_TRUST_LOOPBACK_PROXY', false),
];
