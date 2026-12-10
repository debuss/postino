<?php

declare(strict_types=1);

namespace Postino\Tests\Fixtures\Compile;

use Postino\Attribute\HttpClient;

/**
 * A client without methods yet: #[HttpClient] is enough to be found.
 */
#[HttpClient]
interface BetaClientInterface {}
