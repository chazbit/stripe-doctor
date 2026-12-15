<?php

declare(strict_types=1);

use Chazbit\StripeDoctor\Tests\TestCase;

/*
| Unit tests are plain PHP: no Laravel, no Stripe. Feature tests boot a bare Laravel app
| (Orchestra Testbench) with this package's service provider and a fake Stripe account.
*/
pest()->extend(TestCase::class)->in('Feature');
