<?php
namespace NativePlaywright;

/** A failed expect() assertion. Extends \AssertionError so test frameworks report it as a failure. */
class ExpectError extends \AssertionError
{
}
