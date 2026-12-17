# Worker mode

How audit logging behaves under Octane, FrankenPHP, Swoole, RoadRunner and queue workers.

Nothing crosses a request or job boundary under Octane, a queue worker or a bare worker loop.

- `AuditLogger` is bound with `scoped()`. A runner that clears scoped bindings between requests, like Laravel Octane, gives each request a fresh logger.
- The package does not rely on that. Laravel clears scoped bindings only between queue jobs. The HTTP kernel never does, and neither does `Application::terminate()`. Under a hand-written worker script (`frankenphp_handle_request()` without Octane), the container keeps what it already resolved.
- So the package resets its own state. It clears the deduplication cache and the pending batch when the application terminates and when a queue job ends.
- The flush acts on the logger of the container serving the request. Under Octane, that is the request's clone of the application, not the one booted at startup.
- Nothing else on the logger is tied to a request. The IP address and user agent are read when an event is recorded, never cached.
