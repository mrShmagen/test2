<?php
// Publish only reviewed, complete texts. Keep disabled until the operator approves them.
// Each document: ['version'=>'YYYY-MM-DD', 'text'=>'Full approved plain text'].
return [
    'enabled' => false,
    'documents' => [
        'terms' => null,
        'privacy' => null,
        'personal_data' => null,
        'loyalty' => null,
        'advertising' => null,
    ],
];
