<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="docs/assets/banner-ru-dark.png">
    <img src="docs/assets/banner-ru-light.png" alt="zen-toolkit: 20 модулей WordPress для хешей CSP, Markdown, llms.txt и обновлений с SHA-256" width="100%">
  </picture>
</p>
<h1 align="center">zen-toolkit</h1>
<p align="center">
  <a href="https://github.com/websanya/zen-toolkit/actions/workflows/ci.yml"><img src="https://github.com/websanya/zen-toolkit/actions/workflows/ci.yml/badge.svg?branch=main" alt="CI"></a>
  <a href="https://github.com/websanya/zen-toolkit/actions/workflows/security.yml"><img src="https://github.com/websanya/zen-toolkit/actions/workflows/security.yml/badge.svg?branch=main" alt="Security"></a>
  <a href="https://github.com/websanya/zen-toolkit/releases/latest"><img src="https://img.shields.io/github/v/release/websanya/zen-toolkit" alt="Release"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--2.0--or--later-green" alt="License: GPL-2.0-or-later"></a>
</p>
<p align="center"><a href="README.md">English</a> · Русский · <a href="https://websanya.github.io/zen-toolkit/ru/">Сайт и документация</a></p>

20 модульных доработок WordPress, выросших из 9 mu-плагинов. Каждый модуль включается своей галочкой в админке, поэтому любое поведение можно отключить или проверить без правки кода.

## Требования

- PHP 8.0 и новее
- WordPress 6.0 и новее
- Опционально nginx и расширение Imagick; зависимые модули проверяют их при загрузке через `includes/zen-deps.php` и пишут на карточке, чего не хватает

## Установка

На действующем сайте перед активацией запишите карту включенных модулей в опцию `zen_modules`; иначе включатся все модули по умолчанию, а одноименные старые mu-плагины вызовут фатал «cannot redeclare».

Устанавливайте готовый архив релиза (в нем нет `tests/`, `site/`, `scripts/`, `examples/`, `.git/` и Markdown-документации, включая `README.md`, `README.ru.md`, `CHANGELOG.md` и `SECURITY.md`, поэтому обновления WordPress работают штатно, а развернутые каталоги плагина не отдают документацию по HTTP):

```bash
wp plugin install https://github.com/websanya/zen-toolkit/releases/latest/download/zen-toolkit.zip --activate
```

## Модули

### Безопасность

| Модуль | Что делает |
|---|---|
| `zen-harden-rest` | Закрывает перечисление пользователей через REST API для анонимных запросов |
| `zen-admin-login-logger` | Пишет входы и выходы администраторов в отдельный журнал с датой, временем и IP |
| `zen-csp` | Считает хеши доверенных inline-скриптов и передает политику nginx через служебный заголовок |
| `zen-contact-form` | Проверяет обязательные поля формы `contact` на сервере, подавляет повторы и сохраняет текст при ошибке |

### Скорость

| Модуль | Что делает |
|---|---|
| `zen-frontend-diet` | Заглушки YouTube и SoundCloud по клику, удаление Twitter `widgets.js`, чистка лишних ссылок в `head` |
| `zen-webp` | Отдает `.webp`-копию рядом с картинкой по заголовку `Accept` |
| `zen-nginx-cache-purge` | Чистит каталог `fastcgi_cache` при публикации и правке записей и новых комментариях |
| `zen-gallery-sizes` | Заменяет обрезку галереи в браузере заранее нарезанными квадратными размерами |

### Разметка и соцсети

| Модуль | Что делает |
|---|---|
| `zen-schema-person` | Чинит граф Yoast с `Person`, должностью, работодателем, `Organization` и разметкой подкастов |
| `zen-og-card` | Рисует карточку 1200x630 для соцсетей из полей владельца |
| `zen-embed-titles` | Добавляет доступные заголовки встроенным плеерам и нумерует их на странице |
| `zen-tg-instantview` | Дописывает `title`, `og:url` и `og:type` на страницах Telegram Instant View |
| `zen-icons` | Разводит иконку вкладки, плитку Windows и аватар Fediverse по трем изображениям |

### Тексты и аналитика

| Модуль | Что делает |
|---|---|
| `zen-typo` | Проставляет неразрывные пробелы и русские правила переносов при выводе |
| `zen-markdown` | Отдает записи и страницы по тому же адресу с расширением `.md` |
| `zen-comment-code-tags` | Разрешает `pre`, `br`, списки и класс у `code` в комментариях |
| `zen-related` | Блок «Еще по теме» по общим меткам, рубрикам и словам заголовка |
| `zen-seo-hygiene` | Ограничивает размер соцкартинок, выравнивает ссылки RSS и PowerPress, отдает `robots.txt` и `llms.txt` |
| `zen-404` | Предлагает публичные записи с похожим слагом на 404 и ведет журнал промахов |
| `zen-metrika` | Отложенная Яндекс.Метрика после первого действия посетителя, с учетом DNT и GPC |

## Перенос на другой сайт

Пути к каталогам не зашиты в код, а определяются на месте через `includes/zen-env.php`. Поля владельца (имя, ссылки на профили, номер счетчика) хранятся в опции `zen_owner` и помечены в реестре ключом `bound`, чтобы сразу было видно, что менять.

Перед первой активацией на новом сайте запишите карту модулей в `zen_modules`, уберите одноименные mu-плагины, задайте `ZEN_NGINX_CACHE_DIR` в `wp-config.php` и выполните `wp rewrite flush`; иначе `/llms.txt` и `.md`-адреса вернут 404.

Если сайтом владеет проект или организация со своими типами записей, достаточно фильтров в теме:

```php
add_filter( 'zen_markdown_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );
add_filter( 'zen_404_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );
add_filter( 'zen_rel_weak_tags', fn( $t ) => array_merge( $t, [ 'series' ] ) );
add_filter( 'zen_llms_pages', fn() => [ 'episodes' => 'реестр выпусков' ] );
add_filter( 'zen_llms_podcast_line', fn() => "- Подкаст: https://example.org/feed/podcast/\n" );
```

Модуль `zen-schema-person` в этом случае остается выключенным; `Organization` задает Yoast, а `llms.txt` берет название и описание сайта.

## Границы данных и CSP

- Публичный Markdown и подсказки 404 исключают записи `password-protected`, `private` и `draft` до чтения кэша.
- `zen-contact-form` работает с HTML Forms (slug `contact`, поля `NAME`, `EMAIL`, `MESSAGE` и `CONSENT=1`). Повторная отправка подавляется на десять минут атомарным ключом HMAC-SHA256 без личных данных. При отказе БД или почты форма сообщает об ошибке и сохраняет текст.
- Внешние вставки (YouTube и SoundCloud) грузятся по клику. Do Not Track и Global Privacy Control останавливают Метрику до подключения отложенного загрузчика; `noscript`-пиксель не используется.
- `zen-csp` включается только при передаче `ZEN_CSP_TEMPLATE` из nginx. Модуль возвращает заголовок `X-Zen-CSP` вместе с HTML, чтобы хеши и разметка лежали в одной записи кэша; nginx скрывает этот заголовок и выдает `Content-Security-Policy`. Доверенным считается только код через `wp_print_inline_script_tag` и `wp_add_inline_script`, `powerpress_header` и точный шаблон перестановки ID в Antispam Bee. Содержимое записей доверия не получает.

### Примеры в репозитории

В репозитории лежат примеры, которые не попадают в архив релиза:

- `examples/nginx/` содержит `http-maps.conf`, `site-wordpress.conf`, `snippets/` и `logrotate-csp-reports` для настройки CSP (`X-Zen-CSP`, `X-Zen-CSP-Exempt`), правил обхода `fastcgi_cache` (включая `TelegramBot` для `zen-tg-instantview`), раздачи `$zen_webp` и ротации журналов отчетов. В `location` со своим `add_header` сниппет заголовков подключается повторно, а на статике `Cache-Control` задан без `always`, чтобы ответы 404 не залипали в кэше браузера.
- `examples/csp-report.php` принимает отчеты на `/__csp_report` вне webroot и вырезает query-строки, фрагменты, userinfo, образцы скриптов, IP и cookies; пути URL сохраняются.

## Обновления

Плагин использует нативный `Update URI` на `https://github.com/websanya/zen-toolkit`. Модуль `includes/zen-updater.php` читает `update.json` из GitHub Releases и сверяет SHA-256 архива `zen-toolkit.zip` через `hash_equals` до распаковки. Обновления доступны в админке и через `wp plugin update zen-toolkit`.

## Локальные проверки

Команда `make check` запускает `php -l`, `node --check`, standalone-тесты PHP, `scripts/build-site.py --check`, проверки CSP и отсутствия `innerHTML`, а также `betterleaks`.

## Безопасность

Сообщайте об уязвимостях приватно, как описано в [SECURITY.md](SECURITY.md).

---

[Поддержать разработку плагина на Boosty](https://boosty.to/websanya)

## Лицензия

GPL-2.0-or-later, как у самого WordPress. Полный текст лежит в [LICENSE](LICENSE).
