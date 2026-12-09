<?php

/*
 * Rate limiter for Bear Framework
 * https://github.com/ivopetkov/rate-limiter-bearframework-addon
 * Copyright (c) Ivo Petkov
 * Free to use under the MIT license.
 */

namespace IvoPetkov\BearFrameworkAddons;

use BearFramework\App;

/**
 *
 */
class RateLimiter
{

    /**
     * Format: function(string $action, string $limit){}
     * 
     * @var null|callable 
     */
    private $limitReachedHandler = null;

    /**
     * 
     * @var array
     */
    private $concurrentActions = [];

    /**
     * Set a function to be called when the limit is reached and the next attempts will fail the specified limit.
     * It there is a limit of 5/m, the handler will be called on the 5th attempt that will also return TRUE. The next one will return FALSE and the handler will not be called.
     * 
     * @param callable $limitReachedHandler Format: function(string $action, string $limit){}
     * @return self
     */
    public function setLimitReachedHandler(callable $limitReachedHandler): self
    {
        $this->limitReachedHandler = $limitReachedHandler;
        return $this;
    }

    /**
     * Attempts an action and checks if the rate limits specified are reached.
     * 
     * @param string $action The name of the action.
     * @param array $limits The limiting rates. Format: [limit1, limit2, ...]
     *     '10/s', '10/m', '10/h', '10/d' - 10 per second, minute (60 seconds), hour (3600 seconds) and day (86400 seconds)
     *     '10/Xs', '10/Xm', '10/Xh', '10/Xd' - 10 per X seconds, X minutes (X*60 seconds), X hours (X*3600 seconds) and X days (X*86400 seconds)
     *     '10/day', '10/week', '10/month' - 10 until the end of the day, week or month
     * @return boolean Returns FALSE if one of the limits is reached.
     */
    public function attempt(string $action, array $limits): bool
    {
        $actionHash = md5($action);
        $currentTime = time();
        $parsedLimits = [];
        $parsedLimitMinTime = null;
        foreach ($limits as $limit) {
            $limitParts = explode('/', $limit);
            if (isset($limitParts[0], $limitParts[1]) && is_numeric($limitParts[0])) {
                $limitValue = (int)$limitParts[0];
                $limitType = $limitParts[1];
                if ($limitType === 'day') {
                    $minLimitTime = strtotime('today midnight', $currentTime);
                } elseif ($limitType === 'week') {
                    $minLimitTime = strtotime('monday this week midnight', $currentTime);
                } elseif ($limitType === 'month') {
                    $minLimitTime = strtotime('first day of this month midnight', $currentTime);
                } elseif ($limitType === 's') {
                    $minLimitTime = $currentTime - 1;
                } elseif ($limitType === 'm') {
                    $minLimitTime = $currentTime - 60;
                } elseif ($limitType === 'h') {
                    $minLimitTime = $currentTime - 3600;
                } elseif ($limitType === 'd') {
                    $minLimitTime = $currentTime - 86400;
                } else if (substr($limitType, -1, 1) === 's') {
                    $minLimitTime = $currentTime - (int)substr($limitType, 0, -1);
                } else if (substr($limitType, -1, 1) === 'm') {
                    $minLimitTime = $currentTime - (int)substr($limitType, 0, -1) * 60;
                } else if (substr($limitType, -1, 1) === 'h') {
                    $minLimitTime = $currentTime - (int)substr($limitType, 0, -1) * 3600;
                } else if (substr($limitType, -1, 1) === 'd') {
                    $minLimitTime = $currentTime - (int)substr($limitType, 0, -1) * 86400;
                } else {
                    throw new \Exception('Invalid limit format (' . $limit . ')!');
                }
                $parsedLimits[] = [$limitValue, $limitType, $minLimitTime];
                if ($parsedLimitMinTime === null || $parsedLimitMinTime > $minLimitTime) {
                    $parsedLimitMinTime = $minLimitTime;
                }
            }
        }

        $filename = $this->getDataFileName($action, 'r');
        $data = $this->getFileData($filename);

        $hasChange = false;

        // Clean up old rate limit entries based on the parsed minimum time
        $newData = [];
        foreach ($data as $dataKey => $dataTimes) {
            $newTimes = [];
            foreach ($dataTimes as $dataTime) {
                if ($dataTime >= $parsedLimitMinTime) {
                    $newTimes[] = $dataTime;
                } else {
                    $hasChange = true;
                }
            }
            if (!empty($newTimes)) {
                $newData[$dataKey] = $newTimes;
            } else {
                $hasChange = true;
            }
        }
        $data = $newData;
        unset($newData);

        $add = true;
        if (isset($data[$actionHash])) {
            foreach ($parsedLimits as $parsedLimit) {
                list($limitValue, $limitType, $minLimitTime) = $parsedLimit;
                $matchedTimes = array_filter($data[$actionHash], function ($time) use ($minLimitTime) {
                    return $time >= $minLimitTime;
                });
                $currentCount = count($matchedTimes);
                if ($currentCount + 1 === $limitValue) {
                    if (is_callable($this->limitReachedHandler)) {
                        call_user_func($this->limitReachedHandler, $action, $limitValue . '/' . $limitType);
                    }
                }
                if ($currentCount >= $limitValue) {
                    $add = false;
                    break;
                }
            }
        } else {
            $data[$actionHash] = [];
        }
        if ($add) {
            $data[$actionHash][] = $currentTime;
            $hasChange = true;
        }
        if ($hasChange) {
            $this->setFileData($filename, $data);
        }
        return $add;
    }

    /**
     * Attempts current visitor IP and checks if the rate limits specified are reached.
     * 
     * @param string $action The name of the action
     * @param array $limits The limiting rates. Format: ['10/s', '10/m', '10/h', '10/d'] for second, minute, hour, and day.
     * @return boolean Returns FALSE if one of the limits is reached.
     */
    public function attemptByIP(string $action, array $limits): bool
    {
        $app = App::get();
        $ip = $app->request->client->ip;
        if ($ip === null) {
            throw new \Exception('Cannot find client IP!');
        }
        return $this->attempt($action . '-ip-' . md5($ip), $limits);
    }

    /**
     * Attempts to start an action and checks if the max concurrent actions limit is reached.
     *
     * @param string $action The name of the action
     * @param int $maxCount The max number of actions of this type that can run at the same time.
     * @param int $timeout The time in seconds after which a concurrent action is considered expired.
     * @return bool Returns TRUE if the action can be started, FALSE if the limit is reached.
     */
    public function attemptConcurrent(string $action, int $maxCount, int $timeout = 60): bool
    {
        $actionHash = md5($action);
        $currentTime = time();
        $filename = $this->getDataFileName($action, 'c');
        $data = $this->getFileData($filename);

        $hasChange = false;

        // Entries store their expiration time, so the expired ones are removed
        $newData = [];
        foreach ($data as $dataKey => $dataTimes) {
            $newTimes = [];
            foreach ($dataTimes as $uniqueKey => $dataTime) {
                if ($dataTime >= $currentTime) {
                    $newTimes[$uniqueKey] = $dataTime;
                } else {
                    $hasChange = true;
                }
            }
            if (!empty($newTimes)) {
                $newData[$dataKey] = $newTimes;
            } else {
                $hasChange = true;
            }
        }
        $data = $newData;
        unset($newData);

        $add = true;
        $uniqueKey = uniqid('', true);
        if (isset($data[$actionHash])) {
            $currentCount = count($data[$actionHash]);
            if ($currentCount + 1 === $maxCount) {
                if (is_callable($this->limitReachedHandler)) {
                    call_user_func($this->limitReachedHandler, $action, $maxCount . '/c');
                }
            }
            if ($currentCount >= $maxCount) {
                $add = false;
            }
        } else {
            $data[$actionHash] = [];
        }
        if ($add) {
            $this->concurrentActions[$actionHash] = $uniqueKey;
            $data[$actionHash][$uniqueKey] = $currentTime + $timeout;
            $hasChange = true;
        }
        if ($hasChange) {
            $this->setFileData($filename, $data);
        }

        return $add;
    }

    /**
     * Releases a previously started concurrent action in the current process.
     *
     * @param string $action The name of the action to release.
     * @return void
     */
    public function releaseConcurrent(string $action): void
    {
        $actionHash = md5($action);
        $filename = $this->getDataFileName($action, 'c');
        $data = $this->getFileData($filename);
        if (isset($data[$actionHash]) && count($data[$actionHash]) > 0) {
            $uniqueKey = $this->concurrentActions[$actionHash] ?? null;
            if ($uniqueKey !== null && isset($data[$actionHash][$uniqueKey])) {
                unset($data[$actionHash][$uniqueKey]);
            }
            if (count($data[$actionHash]) === 0) {
                unset($data[$actionHash]);
            }
            unset($this->concurrentActions[$actionHash]);
            $this->setFileData($filename, $data);
        }
    }

    /**
     * Removes all attempt data.
     *
     * @return self
     */
    public function reset(): self
    {
        $dir = sys_get_temp_dir() . '/';
        $files = scandir($dir);
        foreach ($files as $filename) {
            if (strpos($filename, 'ivopetkov-rate-limiter') === 0) {
                try {
                    @unlink($dir . $filename);
                } catch (\Exception $e) {
                }
            }
        }
        return $this;
    }

    /**
     * 
     * @return string
     */
    private function getDataFileName(string $action, string $type): string
    {
        return sys_get_temp_dir() . '/ivopetkov-rate-limiter-' . $type . '-' . substr(md5($action), 0, 2) . '.php';
    }

    /**
     * 
     * @param string $filename
     * @return array
     */
    private function getFileData(string $filename): array
    {
        $data = is_file($filename) ? include $filename : [];
        if (!is_array($data)) {
            $data = [];
        }
        return $data;
    }

    /**
     * 
     * @param string $filename
     * @param array $data
     * @return void
     */
    private function setFileData(string $filename, array $data): void
    {
        $tempFilename = $filename . '.' . md5(uniqid(true)) . '.tmp';
        file_put_contents($tempFilename, '<?php ' . "\n" . 'return ' . var_export($data, true) . ';');
        try {
            if (is_file($filename)) {
                @unlink($filename);
            }
        } catch (\Exception $e) {
        }
        try {
            @rename($tempFilename, $filename);
        } catch (\Exception $e) {
        }
        if (function_exists('opcache_invalidate')) {
            opcache_invalidate($filename);
        }
    }
}
