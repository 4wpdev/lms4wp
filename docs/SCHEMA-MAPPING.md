# LMS4WP — Schema.org mapping

Where every JSON-LD property comes from. The code is the source of truth:
`includes/Frontend/CourseSchema.php`, `includes/Frontend/LessonSchema.php`, `includes/Frontend/Breadcrumbs.php`,
`includes/Blocks/AuthorBlocks.php`, `includes/Blocks/TagBlocks.php`.

## Output and the graph

| Page | Node | With Yoast SEO | Without Yoast |
|---|---|---|---|
| Course | `Course` `<course-url>#course` | in Yoast's graph; `WebPage.mainEntity` → `#course`; `provider` → Yoast `Organization` `@id` | `<script class="lms4wp-course-schema">` |
| Module | `LearningResource` (Module) `<module-url>#module` | in Yoast's graph; `WebPage.mainEntity` → `#module` | `<script class="lms4wp-module-schema">` |
| Lesson | `LearningResource` + `TechArticle` `<lesson-url>#lesson` | in Yoast's graph; `WebPage.mainEntity` → `#lesson`, no `FAQPage` | `<script class="lms4wp-lesson-schema">` with `@graph` (`WebPage` + lesson) |
| Any LMS page | `BreadcrumbList` `#breadcrumb` | items of Yoast's piece replaced | `<script class="lms4wp-breadcrumb-schema">` |
| Author archive | `ProfilePage` → `Person` | own script | own script |
| Course tag | `CollectionPage` + `DefinedTerm`, `FAQPage` | own script | own script |

Links: `Course.hasPart` → Chapter → `#module` → `#lesson`; `#module.isPartOf` → `#course`; `#lesson.isPartOf` → `#module`
(lesson without a module → `#course`). Every `@id` is built from the permalink.

Off: course front-matter `schema: false` — no Course, Module or Lesson nodes on that course's pages.

Filters: `lms4wp_course_schema`, `lms4wp_module_schema`, `lms4wp_lesson_schema` (node, post).

## Course (`#course`)

| Property | Source |
|---|---|
| `name` | post title |
| `description` | excerpt; else first 40 words of content |
| `url` | permalink |
| `inLanguage` | front-matter `language` (default `en`) |
| `provider` | Organization: site name + home URL (Yoast: `@id` of its Organization) |
| `datePublished` / `dateModified` | WP post dates |
| `image` | featured image |
| `author` | front-matter `author` (WP user) → `Person` from `authors/<login>.md` + `author_same_as` |
| `educationalLevel` | first `lms_level` term |
| `audience[]` | front-matter `audience` → `EducationalAudience.educationalRole` |
| `teaches` | front-matter `skills`; else course-path `to:` |
| `coursePrerequisites[]` | front-matter `requirements` (text) + prerequisite courses (`Course`, name + url) |
| `isPartOf[]` | learning paths → `Collection` (name) |
| `timeRequired`, `hasCourseInstance.courseWorkload` | front-matter `duration` |
| `hasCourseInstance` | `CourseInstance`, `courseMode: Online` |
| `isAccessibleForFree`, `offers` | front-matter `free: true` → `Offer` price 0 USD |
| `hasPart[]` | course-path stages → `LearningResource` (Chapter, `#chapter-N`, name, position, description = stage note) → modules; modules outside the path → direct parts |

## Module (`#module`) — in the course and on the module page

| Property | Source |
|---|---|
| `name`, `url` | module post title, permalink |
| `position` | module number (`menu_order`) |
| `description` | module goal (excerpt) |
| `teaches` | course-path module line: outcome |
| `keywords` | course-path module line: keywords |
| `video` | module promo video: `@id` of the site video page `#video`, or a `VideoObject` for a YouTube Short |
| `hasPart[]` | published lessons → `LearningResource` (Lesson, `@id` `#lesson`, name, url) |
| Module page only: `isPartOf` | `#course` |
| Module page only: `inLanguage`, `isAccessibleForFree`, `author` | from the course |
| Module page only: `datePublished` / `dateModified`, `image` | module post |

## Lesson (`#lesson`)

| Property | Source |
|---|---|
| `@type` | `LearningResource` + `TechArticle`, `learningResourceType: Lesson` |
| `name`, `url` | lesson post title, permalink |
| `description` | excerpt (when set) |
| `position` | place in its module (1-based); lesson without a module — place in the course |
| `isPartOf` | `#module` (else `#course`) |
| `inLanguage`, `author` | from the course |
| `isAccessibleForFree` | lesson open to guests (`LessonAccess::isGuestOpen`) or course `free` |
| `timeRequired` | reading time (`LessonToc::minutes`) → `PT<n>M` |
| `datePublished` / `dateModified` | WP post dates |
| `hasPart[]` | H2 sections, only for lessons open to guests (below) |

### Lesson sections (`hasPart`)

`@id` = `<lesson-url>#<H2 anchor>` (same ids as the lesson contents, `LessonToc`), `name` = H2 text.
The type and children come from the blocks inside the section:

| Block in the section | Section node |
|---|---|
| — | `WebPageElement` |
| `forwp/diagram` | `WebPageElement`, `description` = diagram `description`; `hasPart` `ImageObject` (`contentUrl` = `pngId` attachment, `name` = `title`, `caption`) — only with a PNG |
| `core/code`, `forwp/advanced-code` | `WebPageElement`, `hasPart` `SoftwareSourceCode` (`#code-N`, `text`, `programmingLanguage`, `codeSampleType` = `seoType` or `snippet`, `name` = `seoTitle`, `description` = `seoDescription`; skipped when `seoEnabled: false`) |
| `lms4wp/lesson-terminal`, `lms4wp/lesson-ide`, `forwp-advanced-code/terminal` / `ide` / `graphql` | `LearningResource`, `learningResourceType: Exercise`, `description` = first paragraph (40 words) |
| `forwp/faq` | `WebPageElement`, `hasPart` `Question` + `acceptedAnswer` `Answer` (from 4WP FAQ; `@id` `#faq-N`) |

Not yet: `Exercise.mentions` → tool page (`WebApplication`) — needs separate tool pages.

## Check

- Course edit screen → course data panel: fields, JSON-LD preview, graph check.
- `wp lms4wp course schema <course-slug>` — Course / Module / Lesson nodes and links; `--node=course|<module-slug>|<lesson-slug>` prints a node.
- External: validator.schema.org / Rich Results Test (paste the page source; a local site is not reachable).
