<?php

return [
    // HSTS só é emitido quando a requisição já está em HTTPS.
    'hsts' => filter_var(env('SECURITY_HSTS', true), FILTER_VALIDATE_BOOL),
];
