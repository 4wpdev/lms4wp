# LMS4WP — AIO & LMS Development Checklist

Верхньорівневі вимоги та рекомендації, узгоджені 3 грудня 2026 року. Це план розвитку, а не перелік уже реалізованих функцій.

Стан звірено з кодом плагіна версії 1.21.0 (11 грудня 2026).
Позначки: `[x]` — є, `[~]` — частково, `[ ]` — немає.

## 0. Базова передумова — Crawlability & Indexability

Публічні курси та відкриті навчальні матеріали доступні для пошукових систем і AI-краулерів. Цей рівень є передумовою для наступних 11 пунктів.

> Стан `[~]`: публічні CPT (`includes/PostTypes/*`), публічні сторінки модулів, robots через Yoast (`includes/Content/CourseCompletion.php`).

## 1. Course Architecture & Structure

- [x] Назва, опис, автор, організація, тематика та технології. — назва й опис із полів WP; автор — front-matter `author` + профіль `authors/<login>.md` (`includes/Content/CourseData.php`, `includes/Content/AuthorProfile.php`); організація — назва сайту; тематика — таксономії `lms_direction`, `lms_tag` (`includes/PostTypes/Course.php`).
- [x] Цільова аудиторія, рівень складності, попередні вимоги до знань. — front-matter `audience`, `requirements` (`includes/Content/CourseData.php`), рівень `lms_level`, курси-передумови (`includes/Content/CourseRelations.php`).
- [~] Навчальні цілі та очікувані компетенції. — front-matter `skills`, рядок `to:` і outcome модуля в course-path (`includes/Content/CoursePath.php`); заповнено не в усіх курсах.
- [x] Мова, тривалість, форма навчання, вартість та умови доступу. — front-matter курсу `language`, `duration`, `free` (`includes/Content/CourseData.php`); тривалість уроку `_lms4wp_duration`, `_lms4wp_is_free` (`includes/PostTypes/Lesson.php`); гостьовий доступ (`includes/Content/LessonAccess.php`); продукт WooCommerce; форма — завжди Online.
- [~] Дати публікації й оновлення; інформація про сертифікацію (за наявності). — стандартні дати WP (є в JSON-LD); сертифікації немає.
- [x] Ієрархія: Course → Module → Lesson; теми, заняття, тести, завдання, додаткові матеріали — залежно від курсу. — `includes/PostTypes/` (Course, Module, Lesson, Quiz, PracticeCase), `includes/Content/CourseStructure.php`.
- [x] Послідовність навчання, унікальні URL самостійних сторінок, внутрішні зв’язки та навігація. — `includes/Frontend/Breadcrumbs.php`, `includes/Frontend/LessonToc.php`; карта курсу з якорем `#course-path`, посилання «Course path» на сторінці модуля (`includes/Blocks/CourseBlocks.php`).

## 2. Structured Data — Schema.org / JSON-LD

- [x] Обов’язкова наявність JSON-LD на сторінці курсу в межах вимог LMS4WP. — `Course` (`includes/Frontend/CourseSchema.php`), `BreadcrumbList` (`includes/Frontend/Breadcrumbs.php`); з Yoast — у графі Yoast (`WebPage.mainEntity` → `#course`, `provider` → `#organization`), без Yoast — власний скрипт; вимикається `schema: false`.
- [x] Типи `Course` та `LearningResource`; зв’язки між курсом, модулями й уроками. — `Course.hasPart` → Chapter → `#module` → `#lesson`; сторінка модуля — власний вузол `#module` (`isPartOf` → `#course`), сторінка уроку — `#lesson` (`isPartOf` → `#module`, пункт 2.1); усі `@id` з permalink.
- [~] Динамічна генерація на основі фактичних даних пункту 1 та валідація Schema.org. — генерація з front-matter і структури; перевірка графа (поля, вузли, зв’язки `@id`) у панелі курсу та `wp lms4wp course schema <slug>` (`includes/Frontend/SchemaCheck.php`, `includes/Admin/CourseDataPanel.php`, `includes/CLI/CourseCommand.php`); зовнішня валідація (validator.schema.org / Rich Results) — лише вручну, API немає.
- [x] Повний перелік властивостей і мапінг полів визначити окремо. — `docs/SCHEMA-MAPPING.md`.

Додатково: `ProfilePage`/`Person` на сторінці автора (`includes/Blocks/AuthorBlocks.php`), `CollectionPage`, `DefinedTerm`, `FAQPage` на сторінках тегів (`includes/Blocks/TagBlocks.php`).

Скорочений фрагмент з локалі (`wp lms4wp course schema woocommerce-development --node=course`, домен замінено на прод):

```json
{
  "@context": "https://schema.org",
  "@type": "Course",
  "@id": "https://4wp.dev/courses/woocommerce-development/#course",
  "name": "Modern WooCommerce Development: HPOS, Block Checkout and Gutenberg",
  "inLanguage": "en",
  "provider": {
    "@id": "https://4wp.dev/#organization"
  },
  "educationalLevel": "Intermediate",
  "isAccessibleForFree": true,
  "hasPart": [
    {
      "@type": "LearningResource",
      "learningResourceType": "Chapter",
      "@id": "https://4wp.dev/courses/woocommerce-development/#chapter-1",
      "name": "Inside WooCommerce",
      "position": 1,
      "hasPart": [
        {
          "@type": "LearningResource",
          "learningResourceType": "Module",
          "@id": "https://4wp.dev/modules/woocommerce-development-module-1-wc-system/#module",
          "name": "WooCommerce as a System",
          "teaches": "Code that survives HPOS",
          "hasPart": [
            {
              "@type": "LearningResource",
              "learningResourceType": "Lesson",
              "@id": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/#lesson",
              "name": "Lesson 1.1. Architecture and Tables",
              "url": "https://4wp.dev/lessons/woocommerce-development-lesson-1-1-architecture/"
            }
          ]
        }
      ]
    }
  ]
}
```

### 2.1 JSON-LD окремого уроку

Зразок: `docs/single-lesson-jSOneLD-example.md`. Реалізація: `includes/Frontend/LessonSchema.php` (фільтр `lms4wp_lesson_schema`).

- [x] `WebPage` уроку (граф Yoast): `mainEntity` → `#lesson`, без типу `FAQPage`.
- [x] Вузол `#lesson`: `LearningResource` + `TechArticle`, `learningResourceType: Lesson`, `position`, `inLanguage`, `isAccessibleForFree`, `isPartOf` → модуль (`<module-url>#module`, як у `CourseSchema`); також `author`, `timeRequired`, дати. Урок, закритий для гостей, — без `hasPart`.
- [x] `hasPart` — секції H2 уроку як `WebPageElement` (`@id` = якорі з `includes/Frontend/LessonToc.php`).
- [~] Діаграма → `ImageObject` з прямим URL PNG і описом. — код готовий (атрибути блока `forwp/diagram`: `pngId`, `title`, `description`, `caption`); чекає PNG і опису з 4WP Advanced Code.
- [~] Код → `SoftwareSourceCode` у своїй секції. — є; окремий JSON-LD 4WP Advanced Code (`includes/class-seo-handler.php`) на уроках ще виводиться (робота в Advanced Code).
- [~] Практика → `LearningResource` `Exercise`; `mentions` → сторінка інструмента. — `Exercise` є (секція з термінал / IDE / GraphQL блоком); `mentions` чекає окремих сторінок інструментів.
- [x] Питання уроку → `Question` + `acceptedAnswer` (`Answer`) замість `FAQPage` — питання 4WP FAQ переносяться в секцію уроку на рівні LMS4WP; 4WP FAQ не змінювався.
- [~] Без Yoast — власний `@graph` LMS4WP (FAQPage 4WP FAQ на уроках вимикається). — реалізовано, на локалі не перевірено (Yoast активний).

## 3. llms.txt

- [x] Машиночитаний опис каталогу курсів, короткі описи та посилання на навчальні матеріали. — `/courses/llms.txt` (каталог) і `/courses/<slug>/llms.txt` (курс: факти, модулі, уроки) (`includes/Frontend/CourseLlms.php`); теги — `includes/Blocks/TagBlocks.php`; вимикається `llms: false`.
- [x] Актуалізація відповідно до змін каталогу. — генерується динамічно з опублікованих курсів.

Рекомендація AIO; вплив на індексацію або рекомендації AI не гарантований.

## 4. Public REST API

- [~] Публічний доступ до метаданих, структури та відкритих матеріалів курсів через GET без авторизації. — лише стандартний WP REST (`show_in_rest` у `includes/PostTypes/*`); власних маршрутів немає.
- [ ] Пошук і фільтрація за тематикою, рівнем, мовою та вартістю.
- [~] Захист приватних даних та операцій модифікації. — `map_meta_cap`, ролі (`includes/Users/Roles.php`).

API забезпечує інтеграцію, але сам по собі не гарантує переваги в AI-пошуку.

## 5. MCP — Model Context Protocol

- [ ] MCP Server, інтегрований з LMS4WP; віддалений HTTPS endpoint (Streamable HTTP).
- [ ] Початковий набір MCP Tools: пошук курсів, отримання курсу, модулів та уроків.
- [ ] Авторизація й ідентифікація для персонального прогресу та результатів.
- [ ] LRS (Learning Record Store) — сховище навчальних подій; xAPI (Experience API) — стандарт їх передачі до LRS. Це окремі компоненти, інтегровані з MCP/LMS.
- [ ] SCORM — опціональна підтримка традиційних навчальних пакетів, їх запуску та відстеження прогресу.
- [~] Подальша інтеграція емуляторів, симуляторів, інтерактивних терміналів, тестів, практичних завдань і перевірки результатів. — термінал, IDE, GraphQL (`includes/Integrations/AdvancedCode*.php`), Practice Case, Quiz; через MCP — немає.
- [ ] Можливість проходження курсу в сумісному AI-застосунку без обов’язкового переходу на сайт.

## 6. E-E-A-T — Experience, Expertise, Authoritativeness, Trustworthiness

- [~] Обов’язковий профіль автора курсу. — профіль з `authors/<login>.md`, сторінка автора з блоками `lms4wp/author-profile`, `lms4wp/author-courses` (`includes/Blocks/AuthorBlocks.php`); обов’язковим не є (панель курсу лише попереджає).
- [ ] Релевантне портфоліо, production-проєкти та практичні кейси.
- [ ] Посилання на репозиторії або релевантні фрагменти кейсів, пов’язані з матеріалами курсу.
- [x] Семантичний зв’язок курсу та профілю автора через Schema.org (`author`, `Person`). — `author` у `Course` = `Person` з `AuthorProfile::person()`; `ProfilePage` на сторінці автора.
- [~] Посилання на авторитетні джерела та офіційну документацію. — лише в Practice Case (`_lms4wp_practice_related_doc_url`, `includes/PostTypes/PracticeCase.php`).

## 7. Course Versioning & Maintenance

- [x] Markdown-матеріали курсу в 4WP Content Hub; можливість виділення директорії в окремий Git-репозиторій. — `includes/Import/*`, ADR 0001, 0005.
- [~] Версіонування курсу, Git Tags, Releases, Changelog та доступ до попередніх версій і diff змін. — зберігається лише коміт джерела `_lms4wp_source_commit` (`includes/Import/CourseImporter.php`).
- [ ] На сторінці курсу: поточна версія, посилання на репозиторій і відповідний release, дата створення та останнього оновлення.
- [ ] Технологічний стек і версії ПЗ, актуальні для конкретної версії курсу.
- [~] Регулярна актуалізація матеріалів, зауваження та доповнення. — повторний імпорт (`includes/CLI/CourseCommand.php`, `includes/Queue/ImportQueue.php`).
- [ ] Open-source модель розвитку: визначена ліцензія, contributors, co-authors, co-reviewers, Pull Requests і рецензування змін.

## 8. Instructional Design

- [~] Єдина методологія побудови курсів LMS4WP із параметрами, що адаптуються до конкретного курсу. — формат пакета (`docs/COURSE-FORMAT.md`).
- [~] Вимірювані навчальні результати, послідовність навчання, практичні завдання та критерії оцінювання. — послідовність і практика є; вимірюваних результатів і критеріїв немає.

## 9. Learning Analytics

- [ ] Окремий аналітичний шар над LRS: збір доступних даних, агрегація, обробка та інтерпретація.
- [ ] Зрізи на рівні всієї LMS, окремого курсу, модуля, уроку та студента з відповідними правами доступу.
- [~] Метрики завершення, складності матеріалів, типових помилок та ефективності навчання. — лише прогрес і завершення (`includes/Content/Progress.php`, `includes/Content/CourseCompletion.php`).
- [ ] Візуалізація через аналітичні дашборди.

## 10. Evaluation & Certification

- [~] Оцінювання якості курсу та знань студентів. — Quiz (`includes/PostTypes/Quiz.php`).
- [ ] Відгуки студентів і незалежні експертні рецензії.
- [ ] Зовнішнє підтвердження якості та результатів навчання.
- [ ] Сертифікація — запланований напрям розвитку, наразі відсутній.

## 11. Accessibility & Localization

- [ ] Доступність навчальних матеріалів відповідно до WCAG.
- [ ] Субтитри та текстові транскрипції відео.
- [ ] Багатомовність та локалізація навчальних матеріалів.
