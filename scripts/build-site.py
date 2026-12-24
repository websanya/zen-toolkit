#!/usr/bin/env python3
"""Generate and verify static SEO/GEO pages for zen-toolkit."""

from __future__ import annotations

import argparse
import html
import json
import pathlib
import re
import sys
from typing import Any

ROOT = pathlib.Path(__file__).resolve().parent.parent
SITE = ROOT / "site"

BASE_URL = "https://websanya.github.io/zen-toolkit"
HUB_URL = "https://websanya.github.io/"
REPO_URL = "https://github.com/websanya/zen-toolkit"
RELEASE_URL = f"{REPO_URL}/releases"
VERSION = "2.10.2"
LASTMOD = "2026-12-24"
DATE_PUBLISHED = "2026-08-14"

PERSON_ID = "https://websanya.ru/#/schema/person/d2396e7429f1981ab0b746873ae3a117"
EXTERNAL_PROFILES = [
    "https://github.com/websanya",
    "https://t.me/websanya",
    "https://habr.com/ru/users/websanya/",
    "https://contacts.usetech.ru/websanya/",
]
REL_ME_PROFILES = ["https://websanya.ru/", *EXTERNAL_PROFILES]

CSP = (
    "default-src 'self'; "
    "script-src 'self'; "
    "style-src 'self'; "
    "font-src 'self'; "
    "img-src 'self' data:; "
    "object-src 'none'; "
    "base-uri 'self'; "
    "form-action 'none';"
)

# (slug, EN description, RU description, EN block, RU block)
MODULES: tuple[tuple[str, str, str, str, str], ...] = (
    ("zen-harden-rest",
     "Closes user enumeration through the REST API for anonymous visitors",
     "Закрывает перечисление пользователей через REST API для анонимных запросов",
     "Security", "Безопасность"),
    ("zen-admin-login-logger",
     "Writes admin logins and logouts to a separate audit log with date, time, and IP",
     "Пишет входы и выходы администраторов в отдельный журнал с датой, временем и IP",
     "Security", "Безопасность"),
    ("zen-csp",
     "Builds hashes of trusted inline scripts and passes the policy to nginx through a service header",
     "Считает хеши доверенных inline-скриптов и передает политику nginx через служебный заголовок",
     "Security", "Безопасность"),
    ("zen-contact-form",
     "Validates required fields of the contact form, suppresses repeats, and keeps text on failure",
     "Проверяет обязательные поля формы contact на сервере, подавляет повторы и сохраняет текст при ошибке",
     "Security", "Безопасность"),
    ("zen-frontend-diet",
     "Click-to-load YouTube and SoundCloud facades, strips Twitter widgets.js, trims unused head links",
     "Заглушки YouTube и SoundCloud по клику, удаление Twitter widgets.js, чистка лишних ссылок в head",
     "Speed", "Скорость"),
    ("zen-webp",
     "Serves a .webp copy next to each image based on the Accept header",
     "Отдает webp-копию рядом с картинкой по заголовку Accept",
     "Speed", "Скорость"),
    ("zen-nginx-cache-purge",
     "Purges the fastcgi_cache directory when posts and comments change",
     "Чистит каталог fastcgi_cache при публикации и правке записей и новых комментариях",
     "Speed", "Скорость"),
    ("zen-gallery-sizes",
     "Replaces browser-side cropping of gallery tiles with pre-cut square image sizes",
     "Заменяет обрезку галереи в браузере заранее нарезанными квадратными размерами",
     "Speed", "Скорость"),
    ("zen-schema-person",
     "Repairs the Yoast graph with Person, job title, employer, Organization, and podcast markup",
     "Чинит граф Yoast с Person, должностью, работодателем, Organization и разметкой подкастов",
     "Markup and social", "Разметка и соцсети"),
    ("zen-og-card",
     "Renders a 1200x630 social card from owner profile fields",
     "Рисует карточку 1200x630 для соцсетей из полей владельца",
     "Markup and social", "Разметка и соцсети"),
    ("zen-embed-titles",
     "Gives embedded players an accessible title and numbers multiple players on one page",
     "Добавляет доступные заголовки встроенным плеерам и нумерует их на странице",
     "Markup and social", "Разметка и соцсети"),
    ("zen-tg-instantview",
     "Adds title, og:url, and og:type on Telegram Instant View pages",
     "Дописывает title, og:url и og:type на страницах Telegram Instant View",
     "Markup and social", "Разметка и соцсети"),
    ("zen-icons",
     "Separates the tab favicon, Windows tile, and Fediverse avatar across three image slots",
     "Разводит иконку вкладки, плитку Windows и аватар Fediverse по трем изображениям",
     "Markup and social", "Разметка и соцсети"),
    ("zen-typo",
     "Applies non-breaking spaces and Russian line-break rules on output",
     "Проставляет неразрывные пробелы и русские правила переносов при выводе",
     "Content and analytics", "Тексты и аналитика"),
    ("zen-markdown",
     "Serves posts and pages at the same URL with .md",
     "Отдает записи и страницы по тому же адресу с расширением .md",
     "Content and analytics", "Тексты и аналитика"),
    ("zen-comment-code-tags",
     "Allows pre, br, lists, and class on code in comments so snippets keep formatting",
     "Разрешает pre, br, списки и класс у code в комментариях",
     "Content and analytics", "Тексты и аналитика"),
    ("zen-related",
     "Adds a More on this topic block scored by shared tags, categories, and title words",
     "Блок «Еще по теме» по общим меткам, рубрикам и словам заголовка",
     "Content and analytics", "Тексты и аналитика"),
    ("zen-seo-hygiene",
     "Caps social image sizes, aligns RSS and PowerPress channel links, serves robots.txt and llms.txt",
     "Ограничивает размер соцкартинок, выравнивает ссылки RSS и PowerPress, отдает robots.txt и llms.txt",
     "Content and analytics", "Тексты и аналитика"),
    ("zen-404",
     "Suggests public posts with similar slugs on 404 and logs missed addresses",
     "Предлагает публичные записи с похожим слагом на 404 и ведет журнал промахов",
     "Content and analytics", "Тексты и аналитика"),
    ("zen-metrika",
     "Deferred Yandex Metrika loaded after the first visitor action, respecting DNT and GPC",
     "Отложенная Яндекс.Метрика после первого действия посетителя с учетом DNT и GPC",
     "Content and analytics", "Тексты и аналитика"),
)

CARDS_EN = (
    ("X-Zen-CSP hash collector",
     "zen-csp computes hashes of trusted inline scripts and hands the policy to nginx through a service header, so hashes and markup stay inside the same cache entry."),
    ("Markdown and llms.txt boundaries",
     "zen-markdown serves posts and pages at the same URL with .md, and zen-seo-hygiene emits llms.txt and robots.txt. Password-protected, private, and draft posts stay out."),
    ("Deferred analytics and embeds",
     "zen-metrika loads only after the first visitor action and stops on DNT or GPC. YouTube and SoundCloud facades open on click, so no third party sees the first visit."),
    ("SHA-256 GitHub updater",
     "includes/zen-updater.php reads update.json from GitHub Releases and verifies the zen-toolkit.zip checksum with hash_equals before unpacking."),
)

CARDS_RU = (
    ("Сборщик хешей X-Zen-CSP",
     "Модуль zen-csp считает хеши доверенных inline-скриптов и передает политику nginx через служебный заголовок, чтобы хеши и разметка оставались в одной записи кэша."),
    ("Границы Markdown и llms.txt",
     "Модуль zen-markdown отдает записи и страницы по тому же адресу с расширением .md, а zen-seo-hygiene выдает llms.txt и robots.txt. Закрытые, приватные и черновые записи исключены."),
    ("Приватная аналитика и вставки",
     "Модуль zen-metrika грузится только после первого действия посетителя и останавливается при DNT или GPC. Заглушки YouTube и SoundCloud открываются по клику, и третьи стороны не видят первый визит."),
    ("Обновления с GitHub и SHA-256",
     "Модуль includes/zen-updater.php читает update.json из GitHub Releases и сверяет контрольную сумму zen-toolkit.zip через hash_equals до распаковки."),
)

LIMITS_EN = (
    "nginx is required for X-Zen-CSP hashes and fastcgi_cache purge; the other modules run without it.",
    "zen-contact-form expects an HTML Forms plugin with slug contact and fields NAME, EMAIL, MESSAGE, and CONSENT.",
    "No external telemetry and no wordpress.org auto-sync; updates arrive only from GitHub Releases.",
    "zen-schema-person stays off on organization sites; Yoast handles the Organization entity there.",
)

LIMITS_RU = (
    "nginx нужен для хешей X-Zen-CSP и очистки fastcgi_cache; остальные модули работают и без него.",
    "zen-contact-form ожидает плагин HTML Forms со слагом contact и полями NAME, EMAIL, MESSAGE и CONSENT.",
    "Никакой внешней телеметрии и автосинхронизации с wordpress.org; обновления приходят только из GitHub Releases.",
    "zen-schema-person остается выключенным на сайтах организаций; за Organization там отвечает Yoast.",
)

FAQS_EN = (
    ("Does zen-toolkit require nginx?",
     "Only two features do. X-Zen-CSP hashes need nginx to hide the service header and send the real Content-Security-Policy, and zen-nginx-cache-purge needs the fastcgi_cache directory. Everything else runs on any host. The repo also carries examples/nginx/ for the server wiring and examples/csp-report.php as the report sink."),
    ("How do updates verify the downloaded zip?",
     "includes/zen-updater.php reads update.json from GitHub Releases and compares the SHA-256 checksum of zen-toolkit.zip with hash_equals before unpacking, so a tampered archive never reaches disk."),
    ("Can I enable only some modules on a new site?",
     "Yes. Write the map of enabled modules into the zen_modules option before activating, remove same-named mu-plugins, set ZEN_NGINX_CACHE_DIR in wp-config.php, and run wp rewrite flush."),
)

FAQS_RU = (
    ("Нужен ли zen-toolkit nginx?",
     "Только две функции. Хеши X-Zen-CSP требуют nginx, чтобы скрыть служебный заголовок и выдать настоящий Content-Security-Policy, а zen-nginx-cache-purge нужен каталог fastcgi_cache. Остальное работает на любом хосте. В репозитории есть examples/nginx/ для настройки сервера и examples/csp-report.php как приемник отчетов."),
    ("Как обновления проверяют загруженный архив?",
     "includes/zen-updater.php читает update.json из GitHub Releases и сверяет SHA-256 архива zen-toolkit.zip через hash_equals до распаковки, так что подмененный архив не попадает на диск."),
    ("Можно ли включить только часть модулей на новом сайте?",
     "Да. Перед активацией запишите карту включенных модулей в опцию zen_modules, уберите одноименные mu-плагины и задайте ZEN_NGINX_CACHE_DIR в wp-config.php, затем выполните wp rewrite flush."),
)

_RU_PREPOSITIONS = "в|к|с|о|у|и|а|я"
_NBSP_RE = re.compile(rf"(?<![\w-])({_RU_PREPOSITIONS})\s")


def nbsp_ru(val: str) -> str:
    """Bind single-character Russian prepositions to the next word with U+00A0.

    Only for visible RU body text. Titles, meta tags, JSON-LD, llms.txt,
    and Markdown mirrors must keep plain 0x20 spaces.
    """
    return _NBSP_RE.sub(lambda m: m.group(1) + "\u00a0", val)


def _json_ld(data: dict[str, Any]) -> str:
    raw = json.dumps(data, ensure_ascii=False, indent=2)
    return raw.replace("</", "<\\/")


def _render_page(lang: str) -> str:
    is_ru = lang == "ru"

    def t(s: str) -> str:
        return nbsp_ru(s) if is_ru else s

    prefix = "../" if is_ru else ""
    canonical = f"{BASE_URL}/ru/" if is_ru else f"{BASE_URL}/"
    md_href = f"{BASE_URL}/ru/index.md" if is_ru else f"{BASE_URL}/index.md"
    og_image = f"{BASE_URL}/og-image-ru.png" if is_ru else f"{BASE_URL}/og-image.png"
    og_image_alt = (
        "zen-toolkit · модульные доработки WordPress и хеши CSP"
        if is_ru
        else "zen-toolkit · modular WordPress tweaks and CSP hashes"
    )
    og_locale = "ru_RU" if is_ru else "en_US"
    og_locale_alt = "en_US" if is_ru else "ru_RU"
    html_tag = '<html lang="ru" data-asset-base="../">' if is_ru else '<html lang="en">'

    if is_ru:
        title = "zen-toolkit | 20 модулей WordPress и хеши CSP"
        desc = (
            "Модульный плагин WordPress с 20 переключаемыми модулями для хешей CSP в nginx, "
            "Markdown и llms.txt, аналитики с DNT/GPC и обновлений с SHA-256."
        )
        skip_text = t("Перейти к содержимому")
        hub_label = t("Все проекты")
        theme_labels = (t("Тема авто"), t("Тема светлая"), t("Тема темная"))
        eyebrow = f"WordPress 6.0+ · PHP 8.0+ · v{VERSION}"
        h1 = t("20 модульных доработок WordPress, которые отключаются по одной")
        lead = t(
            "zen-toolkit вырос из девяти mu-плагинов и собрал их в двадцать модулей. "
            "У каждого модуля своя галочка в админке, поэтому любое поведение можно "
            "изолировать без правки кода."
        )
        cta_repo = t("Открыть на GitHub")
        cta_release = t("Релизы и SHA256")
        meta_items = (
            t("20 модулей"),
            t("Ноль runtime-зависимостей"),
            t("хеши X-Zen-CSP"),
            "GPL-2.0-or-later",
        )
        sec_features = t("Ключевые возможности")
        cards = CARDS_RU
        sec_quick = t("Быстрый старт")
        copy_lbl = t("Копировать")
        copied_lbl = t("Скопировано")
        code_install_title = t("Установка и активация через WP-CLI")
        code_install = (
            "# На действующем сайте сначала запишите карту zen_modules\n"
            "wp plugin install https://github.com/websanya/zen-toolkit/releases/latest/download/zen-toolkit.zip --activate"
        )
        code_filters_title = t("Фильтры темы для своих типов записей")
        code_filters = (
            "add_filter( 'zen_markdown_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );\n"
            "add_filter( 'zen_404_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );\n"
            "add_filter( 'zen_rel_weak_tags', fn( $t ) => array_merge( $t, [ 'series' ] ) );\n"
            "add_filter( 'zen_llms_pages', fn() => [ 'episodes' => 'реестр выпусков' ] );\n"
            "add_filter( 'zen_llms_podcast_line', fn() => \"- Подкаст: https://example.org/feed/podcast/\\n\" );"
        )
        sec_modules = t("Все 20 модулей")
        th_module = t("Модуль")
        th_desc = t("Что делает")
        th_block = t("Категория")
        sec_limits = t("Границы и не-цели")
        limits = LIMITS_RU
        sec_faq = t("Частые вопросы")
        faqs = FAQS_RU
        footer_note = t("Автор · Александр Гончаров (websanya) · GPL-2.0-or-later")
        footer_links = (
            (HUB_URL, t("Хаб проектов")),
            (REPO_URL, "GitHub"),
            (f"{BASE_URL}/ru/index.md", "Markdown"),
            (f"{BASE_URL}/llms.txt", "llms.txt"),
            ("https://websanya.ru/", "websanya.ru"),
        )
    else:
        title = "zen-toolkit | 20 modular WordPress tweaks & CSP hashes"
        desc = (
            "Modular WordPress plugin with 20 toggleable tweaks for nginx CSP script hashing, "
            "Markdown and llms.txt endpoints, DNT/GPC analytics, and SHA-256 updates."
        )
        skip_text = "Skip to content"
        hub_label = "All projects"
        theme_labels = ("Theme auto", "Theme light", "Theme dark")
        eyebrow = f"WordPress 6.0+ · PHP 8.0+ · v{VERSION}"
        h1 = "20 modular WordPress tweaks you can switch off one by one"
        lead = (
            "zen-toolkit grew out of nine mu-plugins and consolidated them into twenty modules. "
            "Each module has its own checkbox in the admin screen, so you can isolate any "
            "behavior without editing code."
        )
        cta_repo = "View on GitHub"
        cta_release = "Releases & SHA256"
        meta_items = (
            "20 modules",
            "Zero runtime deps",
            "X-Zen-CSP hashes",
            "GPL-2.0-or-later",
        )
        sec_features = "Key features"
        cards = CARDS_EN
        sec_quick = "Quick start"
        copy_lbl = "Copy"
        copied_lbl = "Copied"
        code_install_title = "Install and activate via WP-CLI"
        code_install = (
            "# On an existing site, write the zen_modules map first\n"
            "wp plugin install https://github.com/websanya/zen-toolkit/releases/latest/download/zen-toolkit.zip --activate"
        )
        code_filters_title = "Theme filters for custom post types"
        code_filters = (
            "add_filter( 'zen_markdown_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );\n"
            "add_filter( 'zen_404_post_types', fn( $t ) => array_merge( $t, [ 'videos' ] ) );\n"
            "add_filter( 'zen_rel_weak_tags', fn( $t ) => array_merge( $t, [ 'series' ] ) );\n"
            "add_filter( 'zen_llms_pages', fn() => [ 'episodes' => 'episode registry' ] );\n"
            "add_filter( 'zen_llms_podcast_line', fn() => \"- Podcast: https://example.org/feed/podcast/\\n\" );"
        )
        sec_modules = "All 20 modules"
        th_module = "Module"
        th_desc = "What it does"
        th_block = "Category"
        sec_limits = "Limits and non-goals"
        limits = LIMITS_EN
        sec_faq = "FAQ"
        faqs = FAQS_EN
        footer_note = "Built by Alexander Goncharov (websanya). GPL-2.0-or-later."
        footer_links = (
            (HUB_URL, "Project hub"),
            (REPO_URL, "GitHub"),
            (f"{BASE_URL}/index.md", "Markdown"),
            (f"{BASE_URL}/llms.txt", "llms.txt"),
            ("https://websanya.ru/", "websanya.ru"),
        )

    if is_ru:
        lang_switch = (
            '        <a class="pill-link" href="../" hreflang="en" lang="en">EN</a>\n'
            '        <a class="pill-link" href="./" aria-current="page">RU</a>'
        )
    else:
        lang_switch = (
            '        <a class="pill-link" href="./" aria-current="page">EN</a>\n'
            '        <a class="pill-link" href="ru/" hreflang="ru" lang="ru">RU</a>'
        )

    person: dict[str, Any] = {
        "@type": "Person",
        "@id": PERSON_ID,
        "name": "Александр Гончаров" if is_ru else "Alexander Goncharov",
        "alternateName": "websanya",
        "url": "https://websanya.ru/",
        "sameAs": list(EXTERNAL_PROFILES),
    }
    webpage: dict[str, Any] = {
        "@type": "WebPage",
        "@id": canonical,
        "url": canonical,
        "name": title,
        "description": desc,
        "isPartOf": {"@id": "https://websanya.github.io/#website"},
        "inLanguage": lang,
        "dateModified": LASTMOD,
        "primaryImageOfPage": og_image,
        "relatedLink": REPO_URL,
    }
    crumbs: dict[str, Any] = {
        "@type": "BreadcrumbList",
        "itemListElement": [
            {"@type": "ListItem", "position": 1, "name": "websanya OSS", "item": HUB_URL},
            {"@type": "ListItem", "position": 2, "name": "zen-toolkit", "item": canonical},
        ],
    }
    software: dict[str, Any] = {
        "@type": ["SoftwareApplication", "SoftwareSourceCode"],
        "name": "zen-toolkit",
        "applicationCategory": "DeveloperApplication",
        "operatingSystem": "Linux, macOS",
        "programmingLanguage": ["PHP", "JavaScript"],
        "softwareVersion": VERSION,
        "datePublished": DATE_PUBLISHED,
        "dateModified": LASTMOD,
        "license": "https://www.gnu.org/licenses/gpl-2.0.html",
        "url": canonical,
        "codeRepository": REPO_URL,
        "downloadUrl": RELEASE_URL,
        "softwareRequirements": "WordPress 6.0+, PHP 8.0+",
        "offers": {"@type": "Offer", "price": "0", "priceCurrency": "USD"},
        "author": {"@id": PERSON_ID},
        "inLanguage": lang,
        "description": desc,
    }
    faq_ld: dict[str, Any] = {
        "@type": "FAQPage",
        "mainEntity": [
            {"@type": "Question", "name": q, "acceptedAnswer": {"@type": "Answer", "text": a}}
            for q, a in faqs
        ],
    }
    ld_graph: dict[str, Any] = {
        "@context": "https://schema.org",
        "@graph": [person, webpage, crumbs, software, faq_ld],
    }

    cards_html = "\n".join(
        f"""        <article class="card">
          <h3>{html.escape(t(heading))}</h3>
          <p>{html.escape(t(body))}</p>
        </article>"""
        for heading, body in cards
    )

    rows_html = "\n".join(
        f"""            <tr>
              <th scope="row"><code>{html.escape(slug)}</code></th>
              <td>{html.escape(t(ru_desc if is_ru else en_desc))}</td>
              <td>{html.escape(t(ru_block if is_ru else en_block))}</td>
            </tr>"""
        for slug, en_desc, ru_desc, en_block, ru_block in MODULES
    )

    limits_html = "\n".join(
        f"          <li>{html.escape(t(item))}</li>" for item in limits
    )

    faq_html = "\n".join(
        f"""        <details class="faq">
          <summary>{html.escape(t(q))}</summary>
          <p>{html.escape(t(a))}</p>
        </details>"""
        for q, a in faqs
    )

    meta_html = "\n".join(f"        <span>{html.escape(m)}</span>" for m in meta_items)
    footer_links_html = "\n".join(
        f'          <a href="{html.escape(href)}">{html.escape(label)}</a>' for href, label in footer_links
    )
    relme_html = "\n".join(
        f'  <link rel="me" href="{html.escape(profile)}">' for profile in REL_ME_PROFILES
    )

    return f"""<!DOCTYPE html>
{html_tag}
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="Content-Security-Policy" content="{CSP}">
  <meta name="color-scheme" content="light dark">

  <meta name="referrer" content="no-referrer">
  <meta id="meta-theme-color" name="theme-color" content="#f4ede0">
  <title>{html.escape(title)}</title>
  <meta name="description" content="{html.escape(desc)}">
  <link rel="canonical" href="{canonical}">
  <link rel="alternate" hreflang="en" href="{BASE_URL}/">
  <link rel="alternate" hreflang="ru" href="{BASE_URL}/ru/">
  <link rel="alternate" hreflang="x-default" href="{BASE_URL}/">
  <link rel="alternate" type="text/markdown" href="{md_href}">
{relme_html}
  <link rel="icon" href="{prefix}favicon.ico" sizes="32x32">
  <link rel="icon" type="image/png" sizes="48x48" href="{prefix}favicon-48x48.png">
  <link rel="icon" type="image/svg+xml" href="{prefix}favicon.svg" sizes="any">
  <link rel="apple-touch-icon" sizes="180x180" href="{prefix}apple-touch-icon.png">
  <link rel="manifest" href="{prefix}site.webmanifest">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="zen-toolkit">
  <meta property="og:title" content="{html.escape(title)}">
  <meta property="og:description" content="{html.escape(desc)}">
  <meta property="og:url" content="{canonical}">
  <meta property="og:image" content="{og_image}">
  <meta property="og:image:type" content="image/png">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta property="og:image:alt" content="{html.escape(og_image_alt)}">
  <meta property="og:locale" content="{og_locale}">
  <meta property="og:locale:alternate" content="{og_locale_alt}">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="{html.escape(title)}">
  <meta name="twitter:description" content="{html.escape(desc)}">
  <meta name="twitter:image" content="{og_image}">
  <meta name="twitter:image:alt" content="{html.escape(og_image_alt)}">
  <script src="{prefix}theme-init.js"></script>
  <link rel="stylesheet" href="{prefix}styles.css">
  <script type="application/ld+json">
{_json_ld(ld_graph)}
  </script>
</head>
<body>
  <a class="skip-link" href="#main">{html.escape(skip_text)}</a>
  <header class="topbar">
    <div class="wrap topbar-inner">
      <a class="brand" href="{canonical}">
        <img class="brand-mark" src="{prefix}favicon.svg" alt="" width="28" height="28">
        <span>zen-toolkit</span>
      </a>
      <nav class="nav-controls" aria-label="Site navigation">
        <a class="pill-link" href="{HUB_URL}">{html.escape(hub_label)}</a>
        <a class="pill-link" href="{REPO_URL}">GitHub</a>
{lang_switch}
        <button
          id="theme-toggle"
          class="theme-btn"
          type="button"
          data-label-system="{html.escape(theme_labels[0])}"
          data-label-light="{html.escape(theme_labels[1])}"
          data-label-dark="{html.escape(theme_labels[2])}"
        >{html.escape(theme_labels[0])}</button>
      </nav>
    </div>
  </header>

  <main id="main" class="wrap">
    <div class="hero">
      <p class="eyebrow">{html.escape(eyebrow)}</p>
      <h1>{html.escape(h1)}</h1>
      <p class="lead">{html.escape(lead)}</p>
      <div class="cta-row">
        <a class="btn btn-primary" href="{REPO_URL}">{html.escape(cta_repo)}</a>
        <a class="btn btn-secondary" href="{RELEASE_URL}">{html.escape(cta_release)}</a>
      </div>
      <div class="meta-strip">
{meta_html}
      </div>
    </div>

    <section aria-labelledby="sec-features">
      <h2 id="sec-features">{html.escape(sec_features)}</h2>
      <div class="grid-2">
{cards_html}
      </div>
    </section>

    <section aria-labelledby="sec-quick">
      <h2 id="sec-quick">{html.escape(sec_quick)}</h2>
      <div class="code-card">
        <div class="code-head">
          <span>{html.escape(code_install_title)}</span>
          <button
            class="copy-btn"
            type="button"
            data-copy-target="code-install"
            data-copy-label="{html.escape(copy_lbl)}"
            data-copied-label="{html.escape(copied_lbl)}"
          >{html.escape(copy_lbl)}</button>
        </div>
        <pre><code id="code-install">{html.escape(code_install)}</code></pre>
      </div>
      <div class="code-card">
        <div class="code-head">
          <span>{html.escape(code_filters_title)}</span>
          <button
            class="copy-btn"
            type="button"
            data-copy-target="code-filters"
            data-copy-label="{html.escape(copy_lbl)}"
            data-copied-label="{html.escape(copied_lbl)}"
          >{html.escape(copy_lbl)}</button>
        </div>
        <pre><code id="code-filters">{html.escape(code_filters)}</code></pre>
      </div>
    </section>

    <section aria-labelledby="sec-modules">
      <h2 id="sec-modules">{html.escape(sec_modules)}</h2>
      <div tabindex="0" role="region" aria-labelledby="sec-modules" class="table-wrap">
        <table>
          <thead>
            <tr>
              <th scope="col">{html.escape(th_module)}</th>
              <th scope="col">{html.escape(th_desc)}</th>
              <th scope="col">{html.escape(th_block)}</th>
            </tr>
          </thead>
          <tbody>
{rows_html}
          </tbody>
        </table>
      </div>
    </section>

    <section aria-labelledby="sec-limits">
      <h2 id="sec-limits">{html.escape(sec_limits)}</h2>
      <ul class="limits-list">
{limits_html}
      </ul>
    </section>

    <section aria-labelledby="sec-faq">
      <h2 id="sec-faq">{html.escape(sec_faq)}</h2>
      <div class="faq-list">
{faq_html}
      </div>
    </section>
  </main>

  <footer>
    <div class="wrap footer-inner">
      <span>{html.escape(footer_note)}</span>
      <div class="footer-links">
{footer_links_html}
      </div>
    </div>
  </footer>
  <script src="{prefix}app.js" defer></script>
</body>
</html>
"""


def _render_404() -> str:
    return f"""<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta http-equiv="Content-Security-Policy" content="{CSP}">
  <meta name="robots" content="noindex">
  <meta name="color-scheme" content="light dark">
  <meta name="referrer" content="no-referrer">
  <meta id="meta-theme-color" name="theme-color" content="#f4ede0">
  <title>404 · zen-toolkit</title>
  <link rel="icon" href="/zen-toolkit/favicon.ico" sizes="32x32">
  <link rel="icon" type="image/png" sizes="48x48" href="/zen-toolkit/favicon-48x48.png">
  <link rel="icon" type="image/svg+xml" href="/zen-toolkit/favicon.svg" sizes="any">
  <link rel="apple-touch-icon" sizes="180x180" href="/zen-toolkit/apple-touch-icon.png">
  <link rel="manifest" href="/zen-toolkit/site.webmanifest">
  <script src="/zen-toolkit/theme-init.js"></script>
  <link rel="stylesheet" href="/zen-toolkit/styles.css">
</head>
<body>
  <main class="wrap hero">
    <p class="eyebrow">HTTP 404</p>
    <h1>Page not found</h1>
    <p class="lead">The requested path does not exist on this site.</p>
    <div class="cta-row">
      <a class="btn btn-primary" href="/zen-toolkit/">English home</a>
      <a class="btn btn-secondary" href="/zen-toolkit/ru/">Русская версия</a>
    </div>
  </main>
</body>
</html>
"""


def _render_llms_txt() -> str:
    definition = (
        "zen-toolkit is a modular WordPress plugin that replaces nine mu-plugins "
        "with twenty toggleable modules. It adds nginx CSP script hashing through "
        "X-Zen-CSP, Markdown and llms.txt endpoints, Yandex Metrika that respects "
        "DNT and GPC, WebP delivery, click-to-load embeds, and GitHub Releases "
        "updates verified by SHA-256 checksums before unpacking."
    )
    return f"""# zen-toolkit

> {definition}

Requires PHP 8.0+ and WordPress 6.0+. License is GPL-2.0-or-later. Twenty toggleable modules across security, speed, markup and social, and content and analytics. Content endpoints skip private, password-protected, and draft posts, and analytics stop on DNT and GPC.

## Pages

- [English landing]({BASE_URL}/): Modular overview with the full module table, quick start, limits, and FAQ.
- [Russian landing]({BASE_URL}/ru/): Русская версия посадочной страницы с таблицей модулей и границами.

## Repository

- [Source code]({REPO_URL}): GitHub repository with releases, update.json, and SHA256SUMS.

## Machine-readable mirrors

- [Markdown EN]({BASE_URL}/index.md): Plain Markdown mirror of the landing page.
- [Markdown RU]({BASE_URL}/ru/index.md): Русское Markdown-зеркало посадочной страницы.
"""


def _md_module_rows(lang: str) -> str:
    idx = 2 if lang == "ru" else 1
    return "\n".join(f"| `{slug}` | {desc} |" for slug, *_, desc, _ in ((m[0], m[1], m[2], m[3], m[4]) for m in MODULES) for desc in [m[idx]] for _ in [None]) if False else "\n".join(
        f"| `{m[0]}` | {m[idx]} |" for m in MODULES
    )


def _render_index_md(lang: str) -> str:
    if lang == "ru":
        return f"""# zen-toolkit

Модульный плагин WordPress с 20 переключаемыми модулями для хешей CSP в nginx, Markdown и llms.txt, аналитики с DNT/GPC и обновлений с SHA-256.

- Посадочная страница · {BASE_URL}/ru/
- Репозиторий · {REPO_URL}
- Релизы и SHA256 · {RELEASE_URL}
- Версия · {VERSION}
- Лицензия · GPL-2.0-or-later

## Быстрый старт

```bash
# На действующем сайте сначала запишите карту zen_modules
wp plugin install https://github.com/websanya/zen-toolkit/releases/latest/download/zen-toolkit.zip --activate
```

## Модули

| Модуль | Что делает |
| --- | --- |
{_md_module_rows("ru")}

## Границы и не-цели

{chr(10).join(f"- {item}" for item in LIMITS_RU)}

## Ссылки

- [Хаб проектов]({HUB_URL})
- [Автор](https://websanya.ru/)
"""
    return f"""# zen-toolkit

Modular WordPress plugin with 20 toggleable tweaks for nginx CSP script hashing, Markdown and llms.txt endpoints, DNT/GPC analytics, and SHA-256 updates.

- Landing page · {BASE_URL}/
- Repository · {REPO_URL}
- Releases and SHA256 · {RELEASE_URL}
- Version · {VERSION}
- License · GPL-2.0-or-later

## Quick start

```bash
# On an existing site, write the zen_modules map first
wp plugin install https://github.com/websanya/zen-toolkit/releases/latest/download/zen-toolkit.zip --activate
```

## Modules

| Module | What it does |
| --- | --- |
{_md_module_rows("en")}

## Limits and non-goals

{chr(10).join(f"- {item}" for item in LIMITS_EN)}

## Links

- [Project hub]({HUB_URL})
- [Author](https://websanya.ru/)
"""


def _render_sitemap() -> str:
    blocks = []
    for loc in (f"{BASE_URL}/", f"{BASE_URL}/ru/"):
        blocks.append(
            f"""  <url>
    <loc>{loc}</loc>
    <lastmod>{LASTMOD}</lastmod>
    <xhtml:link rel="alternate" hreflang="en" href="{BASE_URL}/"/>
    <xhtml:link rel="alternate" hreflang="ru" href="{BASE_URL}/ru/"/>
    <xhtml:link rel="alternate" hreflang="x-default" href="{BASE_URL}/"/>
  </url>"""
        )
    return (
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"\n'
        '        xmlns:xhtml="http://www.w3.org/1999/xhtml">\n'
        + "\n".join(blocks)
        + "\n</urlset>\n"
    )


def _render_robots() -> str:
    return f"""User-agent: *
Allow: /

Sitemap: {BASE_URL}/sitemap.xml
"""


def build_artifacts() -> dict[pathlib.Path, str]:
    return {
        SITE / "index.html": _render_page("en"),
        SITE / "ru" / "index.html": _render_page("ru"),
        SITE / "404.html": _render_404(),
        SITE / "llms.txt": _render_llms_txt(),
        SITE / "index.md": _render_index_md("en"),
        SITE / "ru" / "index.md": _render_index_md("ru"),
        SITE / "sitemap.xml": _render_sitemap(),
        SITE / "robots.txt": _render_robots(),
    }


def _plugin_version() -> str | None:
    path = ROOT / "zen-toolkit.php"
    if not path.is_file():
        return None
    text = path.read_text(encoding="utf-8")
    match = re.search(
        r"^\s*\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)", text, re.MULTILINE
    )
    return match.group(1) if match else None


def _changelog_top() -> tuple[str, str] | None:
    path = ROOT / "CHANGELOG.md"
    if not path.is_file():
        return None
    text = path.read_text(encoding="utf-8")
    match = re.search(
        r"^##\s*\[([0-9]+\.[0-9]+\.[0-9]+)\]\s*-\s*([0-9]{4}-[0-9]{2}-[0-9]{2})",
        text,
        re.MULTILINE,
    )
    return (match.group(1), match.group(2)) if match else None


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description="Build or verify zen-toolkit static site files.")
    parser.add_argument(
        "--check",
        action="store_true",
        help="Fail if version headers or generated site files differ from this script.",
    )
    args = parser.parse_args(argv)

    artifacts = build_artifacts()

    if not args.check:
        for path, content in artifacts.items():
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_text(content, encoding="utf-8")
        print(f"Built {len(artifacts)} site artifacts")
        return 0

    problems: list[str] = []

    php_version = _plugin_version()
    if php_version is None:
        problems.append("zen-toolkit.php: '* Version: X.Y.Z' header not found")
    elif php_version != VERSION:
        problems.append(f"zen-toolkit.php Version {php_version} != build-site.py {VERSION}")

    top = _changelog_top()
    if top is None:
        problems.append("CHANGELOG.md: top '## [X.Y.Z] - YYYY-MM-DD' entry not found")
    else:
        if top[0] != VERSION:
            problems.append(f"CHANGELOG.md version {top[0]} != {VERSION}")
        if top[1] != LASTMOD:
            problems.append(f"CHANGELOG.md date {top[1]} != {LASTMOD}")

    for path, expected in artifacts.items():
        rel = path.relative_to(ROOT)
        if not path.exists():
            problems.append(f"{rel} missing")
        elif path.read_text(encoding="utf-8") != expected:
            problems.append(f"{rel} differs from build_artifacts()")

    if problems:
        print("Check failed:", file=sys.stderr)
        for problem in problems:
            print(f"  - {problem}", file=sys.stderr)
        return 1

    print(f"OK: version headers match and {len(artifacts)} site artifacts match build-site.py")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
