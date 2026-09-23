<?php

return [
    'monthly_price' => (float) env('GOOFISH_ASSISTANT_MONTHLY_PRICE', 15),
    'duration_days' => (int) env('GOOFISH_ASSISTANT_DURATION_DAYS', 30),
    'image_edit_price' => (float) env('GOOFISH_ASSISTANT_IMAGE_EDIT_PRICE', 0.3),
];
