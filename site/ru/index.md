# zen-toolkit

Модульный плагин WordPress с 20 переключаемыми модулями для хешей CSP в nginx, Markdown и llms.txt, аналитики с DNT/GPC и обновлений с SHA-256.

- Посадочная страница · https://websanya.github.io/zen-toolkit/ru/
- Репозиторий · https://github.com/websanya/zen-toolkit
- Релизы и SHA256 · https://github.com/websanya/zen-toolkit/releases
- Версия · 2.10.1
- Лицензия · GPL-2.0-or-later

## Быстрый старт

```bash
# На действующем сайте сначала запишите карту zen_modules
cd wp-content/plugins
git clone https://github.com/websanya/zen-toolkit.git zen-toolkit
wp plugin activate zen-toolkit
```

## Модули

| Модуль | Что делает |
| --- | --- |
| `zen-harden-rest` | Закрывает перечисление пользователей через REST API для анонимных запросов |
| `zen-admin-login-logger` | Пишет входы и выходы администраторов в отдельный журнал с датой, временем и IP |
| `zen-csp` | Считает хеши доверенных inline-скриптов и передает политику nginx через служебный заголовок |
| `zen-contact-form` | Проверяет обязательные поля формы contact на сервере, подавляет повторы и сохраняет текст при ошибке |
| `zen-frontend-diet` | Заглушки YouTube и SoundCloud по клику, удаление Twitter widgets.js, чистка лишних ссылок в head |
| `zen-webp` | Отдает webp-копию рядом с картинкой по заголовку Accept |
| `zen-nginx-cache-purge` | Чистит каталог fastcgi_cache при публикации и правке записей и новых комментариях |
| `zen-gallery-sizes` | Заменяет обрезку галереи в браузере заранее нарезанными квадратными размерами |
| `zen-schema-person` | Чинит граф Yoast с Person, должностью, работодателем, Organization и разметкой подкастов |
| `zen-og-card` | Рисует карточку 1200x630 для соцсетей из полей владельца |
| `zen-embed-titles` | Добавляет доступные заголовки встроенным плеерам и нумерует их на странице |
| `zen-tg-instantview` | Дописывает title, og:url и og:type на страницах Telegram Instant View |
| `zen-icons` | Разводит иконку вкладки, плитку Windows и аватар Fediverse по трем изображениям |
| `zen-typo` | Проставляет неразрывные пробелы и русские правила переносов при выводе |
| `zen-markdown` | Отдает записи и страницы по тому же адресу с расширением .md |
| `zen-comment-code-tags` | Разрешает pre, br, списки и класс у code в комментариях |
| `zen-related` | Блок «Еще по теме» по общим меткам, рубрикам и словам заголовка |
| `zen-seo-hygiene` | Ограничивает размер соцкартинок, выравнивает ссылки RSS и PowerPress, отдает robots.txt и llms.txt |
| `zen-404` | Предлагает публичные записи с похожим слагом на 404 и ведет журнал промахов |
| `zen-metrika` | Отложенная Яндекс.Метрика после первого действия посетителя с учетом DNT и GPC |

## Границы и не-цели

- nginx нужен для хешей X-Zen-CSP и очистки fastcgi_cache; остальные модули работают и без него.
- zen-contact-form ожидает плагин HTML Forms со слагом contact и полями NAME, EMAIL, MESSAGE и CONSENT.
- Никакой внешней телеметрии и автосинхронизации с wordpress.org; обновления приходят только из GitHub Releases.
- zen-schema-person остается выключенным на сайтах организаций; за Organization там отвечает Yoast.

## Ссылки

- [Хаб проектов](https://websanya.github.io/)
- [Автор](https://websanya.ru/)
