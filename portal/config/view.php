<?php

return [
    // الصفحات المجهزة لكل إصدار داخله، لا في التخزين المشترك: يُجهَّز الإصدار الجديد والسابق يعمل.
    'compiled' => env('VIEW_COMPILED_PATH', base_path('bootstrap/cache/views')),
];
