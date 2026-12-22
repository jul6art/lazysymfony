<p align="center">
    <a href="https://devinthehood.com/"><img src="https://github.com/jul6art/symfony-skeleton-generator/blob/master/public/img/logo.png?raw=true" alt="logo dev in the hood" width="400"></a>
</p>

A terminal UI for Symfony applications
======================================

<p align="left">
    <a href="https://opensource.org/licenses/MIT" target="_blank"><img src="https://img.shields.io/badge/License-MIT-yellow.svg" alt="License"></a>
    <img src="https://img.shields.io/static/v1?label=stable&message=v1.0.0&color=0ea5e9" alt="Version">
</p>

Everything your application is doing, in one terminal: the last requests, the logs, the failed messages, the pending
migrations. No browser, no mouse. It keeps running while the application is broken, which is when you need it.

![A session: the last requests, a failed message handled again, a migration waiting](https://raw.githubusercontent.com/jul6art/lazysymfony/master/.github/demo.gif)

Requirements
------------

- PHP ^8.4.1
- Symfony ^8.2
- `symfony/tui` ^8.2, which comes with this package and which Symfony still marks as **experimental**
- a terminal: Linux, macOS, or Windows through WSL

Installation
------------

```shell
composer require --dev jul6art/lazysymfony
```

Then register it in `config/bundles.php` (Flex does this for you):

```php
Jul6Art\LazySymfony\LazySymfonyBundle::class => ['dev' => true, 'test' => true],
```

⚠️ **Never `all`.** This is a development dependency: a production `composer install --no-dev` does not have the class.

Usage
-----

```shell
vendor/bin/lazysymfony
vendor/bin/lazysymfony --console="docker compose exec -T php bin/console"     # when PHP lives in Docker
```

| Key | Action |
| --- | --- |
| `Tab`, `←` `→`, `1`-`9` | change panel |
| `↑` `↓`, `PgUp` `PgDn`, `g` `G` | move |
| `Enter` | detail of the row |
| `/` | search: every word has to match |
| `o` | open the source in your editor, from `framework.ide` |
| `l` | in the logs, the lowest level shown |
| `!` | the whole text of the last error |
| `?` | the keys of the current panel, its actions included |
| `q`, `Ctrl+C` | quit |

The log is `var/log/dev.log`, or the latest `var/log/dev-*.log` when it rotates. Another one, or your own pattern:
`--log='var/log/shop-*.log'`. Set `NO_COLOR=1` to do without colors: nothing is said by the color alone.

### Panels

| Panel | Needs |
| --- | --- |
| Logs, Routes | nothing |
| Requests | `symfony/web-profiler-bundle` |
| Messenger | `symfony/messenger` |
| Migrations | `doctrine/doctrine-migrations-bundle` |
| Scheduler | `symfony/scheduler` |

A panel without its source does not show up. The visible one is refreshed about every two seconds, by a console command in a
process of its own: that is why a broken application does not take the interface down with it. The last rows stay, marked as
old, with the error; the log is read directly.

Passwords, tokens and authorization headers are masked before anything leaves the application.

⚠️ An action that changes something, such as retrying a message or running a migration, always asks first, naming what it
touches. It is refused outside the `dev` environment.

Configuration
-------------

```yaml
# config/packages/dev/lazysymfony.yaml
lazysymfony:
    integrations:
        # auto (default): used when present. true: required, the container fails to compile without it. false: never.
        devtools: auto
```

Integrations
------------

**None of these packages is needed.** Each one adds something when it is installed *and* registered in the current
environment; a compiler pass decides, and removes the rest from the container.

| Package | What it adds |
| --- | --- |
| `symfony/web-profiler-bundle` | The requests panel |
| `symfony/messenger` | The Messenger panel: transports, failed messages, retry |
| `symfony/scheduler` | The scheduled tasks panel |
| `doctrine/doctrine-migrations-bundle` | The migrations panel |
| `jul6art/audit-bundle` | The panel of the latest audited writes |
| `jul6art/setting-bundle` | The settings panel, where a value can be changed |
| `jul6art/acl-bundle` | The "can this person do that?" panel |
| `jul6art/doctrine-mcp` | The entities panel |
| `jul6art/devtools` | The workflow pages of a route |

`bin/console lazysymfony:about` shows the state of each integration and what to do about it:

| State | Meaning |
| --- | --- |
| `active` | in use |
| `not_installed` | the package is missing |
| `not_registered` | installed, but its bundle is not enabled in this environment |
| `not_configured` | enabled, but the service it needs is missing |
| `disabled` | turned off in the configuration |

### Write a panel

Implement `PanelInterface` in your bundle or application. Nothing to declare: the service is found by autoconfiguration.

```php
use Jul6Art\LazySymfony\Panel\Action;
use Jul6Art\LazySymfony\Panel\PanelInterface;
use Jul6Art\LazySymfony\Panel\PanelQuery;
use Jul6Art\LazySymfony\Panel\PanelResult;
use Jul6Art\LazySymfony\Panel\Row;

final readonly class CouponPanel implements PanelInterface
{
    public function __construct(private CouponRepository $coupons)
    {
    }

    public static function id(): string
    {
        return 'coupons';
    }

    public function title(): string
    {
        return 'Coupons';
    }

    public function rows(PanelQuery $query): PanelResult
    {
        // PanelResult::of() keeps the rows that match the search, and no more than the limit.
        return PanelResult::of($query, ['Code', 'Used'], array_map(static fn (Coupon $coupon): Row => new Row(
            id: $coupon->code,
            cells: [$coupon->code, (string) $coupon->used],
            detail: ['Code' => $coupon->code, 'Expires' => $coupon->expiresAt->format('Y-m-d')],
            // Only the actions this row offers, each with the question to confirm.
            actions: $coupon->active ? ['disable' => sprintf('Disable the coupon "%s"?', $coupon->code)] : [],
        ), $this->coupons->latest($query->limit + 1)));
    }

    public function actions(): array
    {
        return [new Action('disable', 'd', 'disable', function (string $code): string {
            $this->coupons->disable($code);

            return 'Disabled.';
        })];
    }
}
```

An action changes something unless you say `mutates: false`. With `irreversible: true`, the id of the row has to be typed.
Nothing in this contract depends on `symfony/tui`.

### For a script

What the interface shows is one command away, without a terminal:

```shell
bin/console lazysymfony:panel messenger --search=invoice
bin/console lazysymfony:panel routes --json
bin/console lazysymfony:action migrations apply 'DoctrineMigrations\Version20260101000000' --yes
```

Quality assurance
-----------------

```shell
composer qa            # cs-check + rector-check + phpstan (level max) + phpunit
```

The CI also runs the `lowest` dependency set, and a `standalone` job that installs this package in a new Symfony project
and checks that it pulled no other `jul6art/*` package.

Contributing
------------

Bug reports and pull requests are welcome: read [CONTRIBUTING.md](.github/CONTRIBUTING.md) first. For a security problem,
follow [SECURITY.md](.github/SECURITY.md) instead of opening an issue.

This is an independent project. It is not affiliated with Symfony SAS or the Doctrine project.

License
-------

lazysymfony is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

&copy; 2026 [Jul6Art](https://devinthehood.com/)
