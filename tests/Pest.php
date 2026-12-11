<?php

use CodebarAg\Zammad\Tests\Support\FakeZammad;
use CodebarAg\Zammad\Tests\TestCase;
use Illuminate\Support\Facades\Event;

uses(TestCase::class)->in(__DIR__);

// The tests in the `api` group talk to the in-memory FakeZammad by default.
// ZAMMAD_LIVE_TESTS=true (composer test-live) sends them to a real instance instead.
uses()->beforeEach(function () {
    Event::fake();

    if (! FakeZammad::live()) {
        FakeZammad::install();
    }
})->afterEach(function () {
    if (! FakeZammad::live()) {
        FakeZammad::uninstall();
    }
})->in(__DIR__);
