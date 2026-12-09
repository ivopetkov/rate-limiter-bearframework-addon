<?php

/*
 * Rate limiter for Bear Framework
 * https://github.com/ivopetkov/rate-limiter-bearframework-addon
 * Copyright (c) Ivo Petkov
 * Free to use under the MIT license.
 */

/**
 * @runTestsInSeparateProcesses
 */
class RateLimiterTest extends BearFramework\AddonTests\PHPUnitTestCase
{

    /**
     * 
     */
    public function testDefaults()
    {
        $app = $this->getApp();

        $limitReachedData = null;
        $app->rateLimiter->setLimitReachedHandler(function (string $action, string $limit) use (&$limitReachedData): void {
            $limitReachedData = [$action, $limit];
        });

        $app->rateLimiter->reset();

        $action = 'action1';
        $limit1 = '3/m';
        $limit2 = '4/h';

        // OK
        $this->assertTrue($app->rateLimiter->attempt($action, [$limit1, $limit2]));
        $this->assertNull($limitReachedData);

        // OK
        $this->assertTrue($app->rateLimiter->attempt($action, [$limit1, $limit2]));
        $this->assertNull($limitReachedData);

        // OK + Limit reached for 3/m
        $this->assertTrue($app->rateLimiter->attempt($action, [$limit1, $limit2]));
        $this->assertTrue($limitReachedData[0] === $action);
        $this->assertTrue($limitReachedData[1] === $limit1);
        $limitReachedData = null;

        // FAIL because of 3/m
        $this->assertFalse($app->rateLimiter->attempt($action, [$limit1, $limit2]));
        $this->assertNull($limitReachedData);

        // Wait
        sleep(61);

        // OK + Limit reached for 4/h
        $this->assertTrue($app->rateLimiter->attempt($action, [$limit1, $limit2]));
        $this->assertTrue($limitReachedData[0] === $action);
        $this->assertTrue($limitReachedData[1] === $limit2);
        $limitReachedData = null;

        // FAIL because of 4/h
        $this->assertFalse($app->rateLimiter->attempt($action, [$limit1, $limit2]));
        $this->assertNull($limitReachedData);

        // Test others
        $this->assertTrue($app->rateLimiter->attempt('other1', ['2/d', '2/3d']));
        $this->assertTrue($app->rateLimiter->attempt('other2', ['2/day']));
        $this->assertTrue($app->rateLimiter->attempt('other3', ['2/week']));
        $this->assertTrue($app->rateLimiter->attempt('other4', ['2/month']));
    }

    /**
     * 
     * @return void
     */
    public function testAttemptByIP()
    {
        $app = $this->getApp();

        $limitReachedData = null;
        $app->rateLimiter->setLimitReachedHandler(function (string $action, string $limit) use (&$limitReachedData): void {
            $limitReachedData = [$action, $limit];
        });

        $app->rateLimiter->reset();

        $app->request->client->ip = '155.155.155.155';
        $this->assertTrue($app->rateLimiter->attemptByIP('action1', ['1/m', '1/d']));
    }

    /**
     * 
     * @return void
     */
    public function testAttemptConcurrent()
    {
        $app = $this->getApp();

        $limitReachedData = null;
        $app->rateLimiter->setLimitReachedHandler(function (string $action, string $limit) use (&$limitReachedData): void {
            $limitReachedData = [$action, $limit];
        });

        $app->rateLimiter->reset();

        $this->assertTrue($app->rateLimiter->attemptConcurrent('action1', 2));
        $app->rateLimiter->releaseConcurrent('action1');
        $this->assertTrue($app->rateLimiter->attemptConcurrent('action1', 2));
        $app->rateLimiter->releaseConcurrent('action1');
        $this->assertTrue($app->rateLimiter->attemptConcurrent('action1', 2));
        $this->assertTrue($app->rateLimiter->attemptConcurrent('action1', 2));
        $this->assertTrue($limitReachedData[0] === 'action1');
        $this->assertTrue($limitReachedData[1] === '2/c');
        $limitReachedData = null;
        $this->assertFalse($app->rateLimiter->attemptConcurrent('action1', 2));
        $this->assertFalse($app->rateLimiter->attemptConcurrent('action1', 2));

        $this->assertTrue($app->rateLimiter->attemptConcurrent('action2', 2, 3));
        $this->assertTrue($app->rateLimiter->attemptConcurrent('action2', 2, 3));
        sleep(5);
        $this->assertTrue($app->rateLimiter->attemptConcurrent('action2', 2, 3));
        $this->assertTrue($app->rateLimiter->attemptConcurrent('action2', 2, 3));
        $this->assertFalse($app->rateLimiter->attemptConcurrent('action2', 2, 3));

        $this->assertTrue($app->rateLimiter->attemptConcurrent('action3', 1, 10));
        sleep(2);
        $this->assertFalse($app->rateLimiter->attemptConcurrent('action3', 1, 10));
    }
}
