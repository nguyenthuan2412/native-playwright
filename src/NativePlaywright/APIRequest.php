<?php
namespace NativePlaywright;

/** Playwright::request(): factory for standalone HTTP clients. */
final class APIRequest
{
    /** See APIRequestContext::__construct() for options. */
    public function newContext(array $options = []): APIRequestContext
    {
        return new APIRequestContext($options);
    }
}
