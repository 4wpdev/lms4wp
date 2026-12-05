# LMS4WP Roadmap

## 🔥 Hotfix / Bugfix (додано 2026-11-17)

- [ ] **HOTFIX:** Можливість працювати з курсом через AI-агента (агент має зайти на курс і почати навчання). Привід: Google AI Mode не зміг зайти на курс "Git Basics".
- [ ] `llms.txt` — якщо доречно.
- [ ] **BUG (2026-12-04):** навігація «наступний урок» пропускає сторінку модуля. Урок за уроком — ок, але з останнього уроку модуля N кнопка веде одразу на перший урок модуля N+1, і сторінка модуля N+1 (`module.md`: хук, схема, таблиця) не показується. Очікувано: останній урок модуля → сторінка наступного модуля → його перший урок; так само «назад» з першого уроку → сторінка модуля. Помічено на курсі OpenCart (4wpdev.local, #10497).

## Version 1.0.0 - MVP (Minimum Viable Product)

### Phase 1: Foundation ✅
- [x] Project structure setup
- [x] PSR-4 autoloading with Composer
- [x] Core plugin architecture
- [x] Database schema design
- [x] Basic activation/deactivation

### Phase 2: Core Features
- [ ] Post Types implementation (Course, Lesson, Quiz)
- [ ] Service layer (CourseService, LessonService, etc.)
- [ ] Repository pattern for database operations
- [ ] Basic enrollment system
- [ ] Progress tracking

### Phase 3: WooCommerce Integration
- [ ] WooCommerce dependency check
- [ ] Product-Course mapping
- [ ] Order-based access granting
- [ ] User authentication bridge

### Phase 4: MCP Integration
- [ ] WordPress MCP protocol implementation
- [ ] MCP contexts registration
- [ ] MCP resources (Course, Lesson, Progress, Product)
- [ ] MCP tools (EnrollUser, GrantAccess, etc.)
- [ ] MCP schemas (JSON schemas)

### Phase 5: AI Integration
- [ ] AI Manager with provider abstraction
- [ ] OpenAI provider
- [ ] Anthropic provider
- [ ] Local LLM provider support
- [ ] AI prompts system
- [ ] AI actions implementation

### Phase 6: Admin Interface
- [ ] Admin menu structure
- [ ] Settings page
- [ ] Course management UI
- [ ] Course-Product mapping UI

### Phase 7: Frontend
- [ ] Template system
- [ ] Shortcodes
- [ ] Access control
- [ ] User dashboard (My Courses)

### Phase 8: REST API
- [ ] MCP Bridge Controller
- [ ] REST endpoints for MCP integration

---

## Version 1.1.0 - Enhanced Features

### Gutenberg Blocks
- [ ] AI Tutor block
- [ ] Course List block
- [ ] Course Progress block
- [ ] Block editor integration

### Advanced Features
- [ ] Quiz system with multiple question types
- [ ] Certificate generation
- [ ] Email notifications
- [ ] Progress analytics

---

## Version 1.2.0 - Developer Experience

### Testing & Quality
- [ ] Unit tests setup
- [ ] Integration tests
- [ ] Code coverage
- [ ] PHPUnit configuration

### CI/CD
- [ ] GitHub Actions workflow
- [ ] Automated testing
- [ ] Code quality checks (PHPCS, PHPStan)
- [ ] Automated deployment

### Documentation
- [ ] Developer documentation
- [ ] API documentation
- [ ] User guide
- [ ] Code examples

---

## Version 2.0.0 - Advanced Features

### Multi-language Support
- [ ] Full i18n implementation
- [ ] Translation files
- [ ] RTL support

### Advanced Analytics
- [ ] Learning analytics dashboard
- [ ] Progress reports
- [ ] User engagement metrics
- [ ] Course completion statistics

### Integrations
- [ ] Additional payment gateways
- [ ] Email marketing integrations
- [ ] CRM integrations
- [ ] Third-party LMS compatibility

---

## Long-term Vision

### Community & Ecosystem
- [ ] Plugin marketplace
- [ ] Extension system
- [ ] Developer API
- [ ] Community contributions

### Enterprise Features
- [ ] Multi-site support
- [ ] Advanced permissions
- [ ] SSO integration
- [ ] Enterprise support

---

## Notes

- This roadmap is subject to change based on community feedback and priorities
- MVP focuses on core functionality to establish a solid foundation
- Each version builds upon the previous, ensuring stability and backward compatibility
- Community contributions and feedback are welcome

---

**Current Focus**: Version 1.0.0 MVP - Foundation and Core Features

