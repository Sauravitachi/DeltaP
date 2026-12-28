<?php

if (!function_exists('imageNotFoundUrl')) {
    /**
     * Helper to get the default image URL when one is missing.
     */
    function imageNotFoundUrl()
    {
        return asset('not-found-image.png');
    }
}
