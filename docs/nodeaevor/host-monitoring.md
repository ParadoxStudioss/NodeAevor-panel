# Host measurements on Admin → Nodes

**Reachable** means the authenticated system inventory request succeeded.
It does not prove that the host collector, scheduler or queue worker is running.
Reserved memory and disk are allocation totals. The three meters above them
measure the OS visible to Wings and the filesystem containing its data directory.

## Enable sampling

* Use Linux Wings with a trusted HTTPS node address. Allow authenticated
  GET requests to both `/api/system` and `/api/nodeaevor/telemetry` through
  the proxy. Do not publish daemon credentials or bypass certificate verification.
* Set `NODEAEVOR_HOST_TELEMETRY=true` in the **Wings process environment**.
  With systemd the service override is `[Service]` followed by
  `Environment=NODEAEVOR_HOST_TELEMETRY=true` on a new line. Apply the override
  on a planned Wings restart. A Panel environment variable cannot enable Wings.
* Set `NODEAEVOR_MONITORING=true` in Panel. Apply the normal migrations and
  refresh any cached Laravel configuration. Run `php artisan schedule:run`
  every minute as the Panel service account.
* Use an asynchronous queue. By default supervise a worker such as
  `php artisan queue:work --queue=nodeaevor-telemetry --sleep=1 --timeout=30`.
  Alternatively set `NODEAEVOR_MONITORING_SHARED_QUEUE=true` in Panel and
  supervise the connection's default queue. For a stock Redis connection this
  is normally `standard`. Keep ordinary application workers running. Restart
  long-lived workers after code or configuration changes. Existing jobs do
  not move between queues. Keep retry visibility longer than worker timeout.

## Check an upgrade without revealing secrets

From the Panel directory, use the same PHP and service account as the scheduler.

```sh
git rev-parse HEAD
php -v
php artisan migrate:status | grep -iE 'nodeaevor|monitor|telemetry'
php artisan schedule:list | grep nodeaevor:host-monitoring
php artisan tinker --execute='foreach (\Pterodactyl\Models\Node::query()->cursor() as $node) { $m = \Pterodactyl\Services\NodeAevor\Stage12\AdminNodeMetrics::for($node); dump([$node->id, $m["state"], $m["observed_at"], $m["shared_queue"]]); }'
```

The last command reads persisted state with the updated Panel. The browser also
consults the running daemon's capability. On a systemd Wings host, substitute
the installed unit name if different. This prints only the active binary hash
and whether the exact opt-in is present, never the environment.

```sh
pid=$(systemctl show wings -p MainPID --value)
if [ "$pid" -gt 0 ]; then
    sudo sha256sum "/proc/$pid/exe"
    sudo grep -zqx 'NODEAEVOR_HOST_TELEMETRY=true' "/proc/$pid/environ"
    echo "collector flag check $? (0 enabled, 1 absent, 2 unreadable)"
fi
```

A version string such as `develop` cannot identify a binary. Compare the
running hash with the exact approved build. Do not paste service environments,
authorization headers, daemon configuration or unfiltered logs into tickets.

## Interpret results

* **Inventory only** can indicate older Wings, an inactive collector or a
  proxy returning 404, 405 or 501. Updated Wings explicitly identifies
  disabled collection in authenticated inventory.
* **No monitor result** or **overdue** means check the minute schedule, queue
  selection, worker health, clock synchronization and trust store of the worker.
  A fresh connectivity check alone does not enqueue a sample.
* A root administrator can choose **Collect host sample** when a poll is due.
  This runs one real monitor cycle, including configured incident rules.
  It respects the same lock and backoff. It does not replace the scheduler.
* Memory and disk can appear on the first sample. CPU needs two comparable
  counters from the same boot. Verify that measurement times advance across
  two scheduled polls. A stale sample clears the meters, including when
  automatic connectivity checks are unchecked.
