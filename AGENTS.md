# zen-toolkit

Публичный WordPress-плагин zen-toolkit. 20 модулей, PHP 8.0+, WordPress 6.0+, без runtime-зависимостей.

## Правила

- Не коммитить секреты, приватные IP, внутренние хосты и локальные пути.
- Не менять существующие опции БД `zen_modules`, `zen_env`, `zen_owner` несовместимо.
- Соблюдать WPCS и совместимость с PHP 8.0.

## Проверка перед коммитом или релизом

Запускать `make check` (цели `lint`, `test`, `site-check`, `secrets`).

## Чеклист выпуска vX.Y.Z

1. Обновить `Version:` в `zen-toolkit.php`.
2. Обновить `CHANGELOG.md`, `README.md`, `README.ru.md`, а также `VERSION` и `LASTMOD` в `scripts/build-site.py`.
3. Пересобрать `site/` командой `python3 scripts/build-site.py`.
4. Прогнать `make check`.

## PR

Мержить обычным merge commit, без squash и rebase.
