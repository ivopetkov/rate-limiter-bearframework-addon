# Rate limiter

Rate limiting addon for [Bear Framework](https://bearframework.com/).

It can be used to limit requests or other actions by an identifier such as an IP address, user ID, or API key.

## Installation

Install the addon with Composer:

```bash
composer require ivopetkov/rate-limiter-bearframework-addon
```

Add the addon to your Bear Framework application:

```php
use BearFramework\App;

$app = App::get();

$app->addons->add('ivopetkov/rate-limiter-bearframework-addon');
```

## Usage

Use `$app->rateLimiter->attempt()` to check the limits before performing an action. The `attempt` function returns `FALSE` when a limit is reached.

```php
// Allow up to 10 requests per minute for the specified user.
if (!$app->rateLimiter->attempt('user-' . $userID, ['10/m'])) {
	http_response_code(429);
	exit('Too many requests');
}
```

`attemptByIP` uses the IP address of the current visitor as the identifier.

```php
// Allow up to 10 login attempts per minute for the current IP address.
if (!$app->rateLimiter->attemptByIP('login', ['10/m'])) {
	http_response_code(429);
	exit('Too many requests');
}

// Process the login request
```


## Multiple limits

You can configure multiple limits. If any of them is reached, the attempt fails.

```php
// Allow up to 10 login attempts per minute and 20 per day for the current IP address.
if (!$app->rateLimiter->attemptByIP('login', ['10/m', '20/d'])) {
	http_response_code(429);
	exit('Too many requests');
}
```

## Limit value examples

Limits use a count and a time period, separated by a slash. The examples below show the supported formats and how each period is interpreted.

| Limit | Meaning |
| --- | --- |
| `10/s` | 10 actions per second |
| `10/m` | 10 actions per minute (60 seconds) |
| `10/h` | 10 actions per hour (3600 seconds) |
| `10/d` | 10 actions per day (86400 seconds) |
| `10/5s` | 10 actions per 5 seconds |
| `10/5m` | 10 actions per 5 minutes (5\*60 seconds) |
| `10/5h` | 10 actions per 5 hours (5\*60\*60 seconds) |
| `10/5d` | 10 actions per 5 days (5\*24\*60\*60 seconds) |
| `10/day` | 10 actions from the start of the current day (midnight) |
| `10/week` | 10 actions from the start of the current week (Monday midnight) |
| `10/month` | 10 actions from the start of the current month (1st day midnight) |

The `day`, `week` and `month` limits are reset when the calendar period changes.

## Limit concurrency

You can limit how many actions run at the same time. The `attemptConcurrent` function returns `FALSE` when the maximum number of concurrent actions has been reached. Call `releaseConcurrent` when the action is completed.

The third argument is a timeout in seconds (60 by default). A started action that is not released within the timeout (because the process crashed, for example) is considered completed and stops counting.

```php
// Allow up to 2 tasks to be processed concurrently.
if (!$app->rateLimiter->attemptConcurrent('process-tasks', 2, 60)) {
	http_response_code(429);
	exit('Too many requests');
}
try {
	// Process tasks
} finally {
	$app->rateLimiter->releaseConcurrent('process-tasks');
}
```

Note: `releaseConcurrent` releases the action started by the current process.

## Limit reached handler

Get notified when a limit is reached. The handler is called on the attempt that uses the last allowed slot (the 5th attempt for a `5/m` limit, which still succeeds), not on the following failed attempts. The handler receives the action name and the limit (`10/m` for example, or `2/c` for concurrent limits).

```php
$app->rateLimiter->setLimitReachedHandler(function (string $action, string $limit) {
	// Log the action and the limit that was reached.
});
```

## Reset

Remove all stored data (useful in tests):

```php
$app->rateLimiter->reset();
```

## Storage

The data is stored in files in the system temporary directory. This means the limits are per server and are lost if the temporary files are cleared.

## License
Rate limiter is open-source software. It's free to use under the MIT license. See the [license file](https://github.com/ivopetkov/rate-limiter-bearframework-addon/blob/master/LICENSE) for more information.