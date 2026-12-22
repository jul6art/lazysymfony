# CLAUDE.md

Terminal UI for Symfony applications, on `symfony/tui`. Public package, MIT license.

## Rules

- **Standalone**: no `jul6art/*` package in `require`, none named outside of `src/Bridge/`, `config/services.php` and the tests.
- **The interface never boots the application**: one console command per request, in its own process. A broken application must
  not close the interface.
- **`Symfony\Component\Tui` stays in `src/Ui/`**: it is experimental. The contract of a panel does not know it.
- **An action that changes something is refused by the console outside `dev`**, whatever the interface did, and always confirmed.
- **Credentials are masked in `Wire`**, before anything leaves the application, whoever wrote the panel.
- **What the application wrote never drives the terminal**: `Painter::plain()` removes the control characters.
- `PanelInterface`, `PanelResult`, `Row`, `Action` and the JSON of the commands are contracts.
- Everything is in English. One intent per commit, [Conventional Commits](https://www.conventionalcommits.org/).

## Where things are

| Path | Content |
|---|---|
| `src/LazySymfonyBundle.php` | at the root of the namespace: Symfony Flex looks nowhere else |
| `src/Panel/` | the contract of a panel, the registry, what runs an action, the routes panel |
| `src/Command/` | what the console answers, and `Wire`, its format |
| `src/Runner/` | runs the console from the interface, without ever waiting |
| `src/Log/` | the end of the log, read directly |
| `src/Browser/` | what a key does and what is shown, without a terminal |
| `src/Ui/` | the drawing, the keys, the command |
| `src/Bridge/<Package>/` | one bridge per optional package |

## Before a commit

`composer qa` must be green: php-cs-fixer, Rector, PHPStan at `level: max` without a baseline, PHPUnit.

## Good to know

- `IntegrationPass` stays in `TYPE_BEFORE_OPTIMIZATION`, priority 200. Below 100, the container opens the class of a bridge
  whose package is missing. Declare a bridge explicitly, never with `resource:`.
- The screens of `tests/Ui/screens/` are compared as a whole. `UPDATE_SCREENS=1 vendor/bin/phpunit tests/Ui` accepts a change:
  read the difference before a commit.
- Do not add `symfony/flex` here: its recipes would write a `src/Kernel.php`.
