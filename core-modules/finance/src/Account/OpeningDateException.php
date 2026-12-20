<?php

namespace Vereinshafen\Finance\Account;

use RuntimeException;

/** A booking of the account is older than the opening date it should get. */
final class OpeningDateException extends RuntimeException
{
}
