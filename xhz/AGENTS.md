# AGENTS.md - BuildAdmin Development Guide

This document provides guidelines for AI agents working on this BuildAdmin project (ThinkPHP8 + Vue3 + TypeScript).

## Build/Lint/Test Commands

### Backend (PHP/ThinkPHP)

```bash
# Install dependencies
composer install

# Start development server
php think run

# Clear cache
php think clear

# Optimize route cache
php think optimize:route

# Optimize autoload
php think optimize:autoload

# Database migrations
php think migrate

# Generate model from database
php think generate:model table_name
```

### Frontend (web/ directory - Admin Backend)

```bash
# Install dependencies (use pnpm, not npm)
cd web
pnpm install

# Development server
pnpm dev

# Build for production
pnpm build

# Lint code
pnpm lint

# Auto-fix lint issues
pnpm lint-fix

# Format code with Prettier
pnpm format

# TypeScript type checking
pnpm typecheck

# Run a single test (if Jest/Vitest configured)
pnpm test --testNamePattern="test name"
```

### H5 Frontend (h5/ directory - Mobile Frontend)

```bash
# H5 is a uni-app project (Vue 2/3 based)
# Use HBuilderX or command line to build

# Run in development mode (HBuilderX)
# Open h5 folder in HBuilderX and run

# Build for H5
# In HBuilderX: Release -> Build to H5

# Build for other platforms (WeChat Mini Program, etc.)
# In HBuilderX: Release -> Build to other platforms
```

## Code Style Guidelines

### PHP (Backend)

#### General Rules
- **Always use strict types**: `declare(strict_types=1);` at top of every PHP file
- **Line length**: Max 150 characters per line
- **Indentation**: 4 spaces (no tabs)
- ** braces**: Same-line opening brace for classes/functions

#### Naming Conventions
- **Classes**: PascalCase (e.g., `AdminLog`, `TableManager`)
- **Methods & variables**: camelCase (e.g., `getInfo()`, `$adminId`)
- **Constants**: UPPER_SNAKE_CASE (e.g., `DEFAULT_TIMEOUT`)
- **Private/protected members**: Prefix with underscore (e.g., `$_config`, `$_title`)
- **Namespaces**: `app\admin\controller`, `modules\apidoc`, etc.

#### Type Hints & Return Types
- Always use type hints for method parameters
- Always specify return types for methods
- Use `mixed` type when appropriate
- Use `?Type` for nullable types

```php
// Good example
public function getTableList(string $table): array
{
    // ...
}

public function connection(string $name = 'mysql'): ?Connection
{
    // ...
}
```

#### Error Handling
- Use `try-catch` blocks for operations that may throw exceptions
- Catch `Throwable` for maximum compatibility
- Return user-friendly error messages via `$this->error()`
- Log detailed errors server-side, never expose to frontend

```php
try {
    $result = Db::name('table')->find($id);
    $this->success('', $result);
} catch (Throwable $e) {
    $this->error($e->getMessage());
}
```

#### Database Operations
- Use ThinkORM's query builder methods
- Always use parameter binding to prevent SQL injection
- Use `Db::name()` for table operations (auto-prefixes table names)
- Return arrays from models: `->toArray()` when needed

```php
// Good
Db::name('admin')
    ->where('id', $id)
    ->find();

// Bad - vulnerable to SQL injection
Db::query("SELECT * FROM ba_admin WHERE id = $id");
```

#### Imports
- Use `use` statements at top of file
- Group imports by type (PHP core, third-party, local)
- Use aliases when needed to avoid conflicts

```php
use Throwable;
use think\facade\Db;
use think\facade\Cache;
use app\admin\model\AdminLog;
use ba\TableManager;
```

### TypeScript/Vue (Admin Backend - web/)

#### General Rules
- **Line length**: Max 150 characters
- **Indentation**: 4 spaces
- **Quotes**: Single quotes (`'`) preferred
- **Semicolons**: No semicolons at line ends
- **End of line**: LF (Unix style)

#### Naming Conventions
- **Components**: PascalCase (e.g., `TableHeader`, `PopupForm`)
- **Variables & functions**: camelCase (e.g., `baTable`, `getData()`)
- **Constants**: UPPER_SNAKE_CASE (e.g., `ADMIN_INFO`)
- **CSS classes**: kebab-case (e.g., `ba-table-box`)
- **Files**: kebab-case for non-component files (e.g., `common.ts`)

#### TypeScript Rules
- **Strict mode**: Always enabled in `tsconfig.json`
- **Avoid `any`**: Use specific types or `unknown` instead
- **Use interfaces** for object shapes
- **Use types** for unions, intersections, and primitives
- **Explicit return types** for complex functions

```typescript
// Good
interface AdminInfo {
    id: number
    username: string
    nickname: string
    avatar: string
}

function getAdminInfo(id: number): Promise<AdminInfo> {
    return createAxios({ url: `/admin/auth.Admin/info/${id}` })
}

// Avoid
const getData = (params: any): any => { ... }
```

#### Vue Component Structure

```vue
<template>
    <!-- Template content -->
</template>

<script setup lang="ts">
// Imports
// Type definitions
// Composables/setup logic
</script>

<style scoped lang="scss">
// Component styles
</style>
```

#### Vue Script Setup Best Practices
- Use `<script setup lang="ts">` for Vue 3 components
- Use `defineOptions({ name: 'component-name' })` for component naming
- Use `provide()`/`inject()` for cross-component communication
- Import from `/@/` alias for source files
- Use TypeScript types for props and emits

```typescript
import { provide } from 'vue'
import baTableClass from '/@/utils/baTable'
import { useAdminInfo } from '/@/stores/adminInfo'

defineOptions({
    name: 'auth/admin',
})

const baTable = new baTableClass(...)
provide('baTable', baTable)
```

#### Store (Pinia) Structure

```typescript
import { defineStore } from 'pinia'

export const useExampleStore = defineStore('example', {
    state: (): ExampleState => {
        return {
            // State properties
        }
    },
    getters: {
        // Computed properties
    },
    actions: {
        // Action methods
    },
    persist: {
        // Persistence config
    },
})
```

#### API Functions

```typescript
import createAxios from '/@/utils/axios'

export function getList(params: object = {}) {
    return createAxios({
        url: '/admin/example/list',
        method: 'get',
        params,
    })
}

export function addData(data: object) {
    return createAxios({
        url: '/admin/example/add',
        method: 'post',
        data,
    })
}
```

#### Imports Order
1. Vue core imports
2. Vue ecosystem (vue-router, pinia, i18n)
3. Third-party libraries (element-plus, axios, etc.)
4. Custom components
5. Custom utils/stores
6. API imports

```typescript
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { useAdminInfo } from '/@/stores/adminInfo'
import Table from '/@/components/table/index.vue'
import { getList, deleteData } from '/@/api/backend/example'
```

### Common Patterns

#### Response Format (Backend)
- Use `$this->success($msg, $data)` for successful responses
- Use `$this->error($msg, $data, $code)` for errors
- Return JSON responses consistently

```php
// Success
$this->success(__('Operation succeeded'), [
    'list' => $data,
    'total' => $count,
]);

// Error
$this->error(__('Failed to process request'));
```

#### Table Column Definitions (Backend)

```php
protected string $weighField = 'weigh';
protected string|array $defaultSortField = 'id,desc';
protected string|array $quickSearchField = 'name';
```

#### API Response Data (Frontend)

```typescript
interface Response<T> {
    code: number
    msg: string
    data: T
}
```

## File Organization

### Backend Structure
```
app/
├── admin/           # Admin module (controllers, models, validates)
├── api/             # API module
├── common/          # Common controllers, libraries, models
├── command/         # CLI commands
├── event.php        # Event definitions
├── middleware.php   # Middleware registration
└── provider.php     # Service providers
config/             # Configuration files
database/           # Migrations, seeds
extend/             # Custom extensions (ba\* classes)
modules/            # Optional modules (apidoc, workerman, etc.)
```

### Frontend Structure (Admin Backend - web/)
```
web/src/
├── api/             # API function definitions
├── assets/          # Static assets
├── components/      # Reusable components
├── lang/            # i18n language files
├── layouts/         # Page layouts
├── router/          # Vue Router configuration
├── stores/          # Pinia stores
├── styles/          # Global styles
├── utils/           # Utility functions
└── views/           # Page views
```

### H5 Frontend Structure (Mobile Frontend - h5/)
```
h5/
├── api/             # API function definitions
├── components/      # Reusable components
├── mixins/          # Vue mixins (e.g., authMixin)
├── pages/           # Page views
├── pagesGoEasy/     # WebSocket chat pages
├── static/          # Static assets
├── store/           # Vuex stores
├── uni_modules/     # uni-app plugins
├── utils/           # Utility functions
├── App.vue          # App entry component
├── main.js          # Application entry
├── manifest.json    # uni-app manifest config
└── pages.json       # uni-app pages config
```

## Development Workflow

### Creating New Backend Controller
1. Create controller class in `app/admin/controller/`
2. Extend `app\common\controller\Backend`
3. Define `$noNeedLogin` and `$noNeedPermission` arrays
4. Use trait `\app\admin\library\traits\Backend` for CRUD operations

### Creating New Backend Model
1. Create model class in `app/admin/model/`
2. Extend `think\Model`
3. Define `$autoWriteTimestamp` if using auto timestamps
4. Define relationships as methods

### Creating New Frontend Page
1. Create Vue file in `web/src/views/backend/`
2. Use `baTableClass` for standard table CRUD operations
3. Create associated API functions in `web/src/api/backend/`
4. Register route in backend menu system

## Security Guidelines

### Backend
- Validate all inputs using `Validate` class or model validation
- Escape all outputs to prevent XSS
- Use parameterized queries only
- Implement proper authentication/authorization checks
- Log security-relevant operations

### Frontend
- Never expose sensitive data in templates
- Use computed properties for sensitive data transformations
- Implement proper route guards for authentication

## Testing

### Backend Tests
- Tests should be in `tests/` directory (create if missing)
- Use PHPUnit framework
- Create test cases for controllers and models

### Frontend Tests
- Tests use Vitest (configured in web/ directory)
- Test files: `*.spec.ts` or `*.test.ts`
- Component tests: `*.vue.spec.ts`

```bash
# Run all tests
cd web && pnpm test

# Run single test file
pnpm test example.spec.ts

# Run tests with coverage
pnpm test --coverage
```

## Documentation

- Use PHPDoc comments for all classes, properties, and methods
- Use JsDoc/TsDoc comments for TypeScript functions
- Update README.md for user-facing documentation
- Comment complex business logic in code

## IDE Configuration

### VSCode Recommended Extensions
- PHP Intelephense
- Vue - Official
- ESLint
- Prettier - Code formatter
- TypeScript Vue Plugin

### Settings (`.vscode/settings.json`)
```json
{
    "editor.formatOnSave": true,
    "editor.defaultFormatter": "esbenp.prettier-vscode",
    "typescript.preferences.importModuleSpecifier": "non-relative",
    "php.validate.executablePath": "path/to/php.exe"
}
```

## Additional Resources

- ThinkPHP Documentation: https://thinkphp.top/doc
- BuildAdmin Documentation: https://doc.buildadmin.com
- Vue 3 Documentation: https://vuejs.org/guide/
- Element Plus: https://element-plus.org/
- TypeScript: https://www.typescriptlang.org/docs/

### H5 Frontend Code Style (uni-app Vue 2/3)

#### General Rules
- **Line length**: Max 150 characters
- **Indentation**: 4 spaces
- **Quotes**: Single quotes (`'`) preferred
- **Semicolons**: Use semicolons at line ends (JavaScript)
- **Framework**: Vue 2/3 with uni-app
- **State Management**: Vuex (not Pinia)

#### Naming Conventions
- **Components**: PascalCase (e.g., `CustomHeader`, `LoginForm`)
- **Variables & functions**: camelCase (e.g., `getUserInfo()`, `userData`)
- **Constants**: UPPER_SNAKE_CASE (e.g., `API_BASE_URL`)
- **CSS classes**: kebab-case (e.g., `user-info-box`)
- **Files**: kebab-case for non-component files (e.g., `auth.js`)

#### Vue Component Structure (H5)

```vue
<template>
    <view class="h5-container">
        <!-- Template content -->
    </view>
</template>

<script>
import { mapState, mapActions } from 'vuex'

export default {
    name: 'pageName',
    components: {
        // Components
    },
    props: {
        // Props
    },
    data() {
        return {
            // Data properties
        }
    },
    computed: {
        ...mapState(['userInfo']),
        // Computed properties
    },
    onLoad(options) {
        // Page load
    },
    methods: {
        ...mapActions(['fetchUserData']),
        // Methods
    }
}
</script>

<style lang="scss" scoped>
.h5-container {
    // Styles
}
</style>
```

#### Vuex Store Structure (H5)

```javascript
// store/index.js
import Vue from 'vue'
import Vuex from 'vuex'

Vue.use(Vuex)

export default new Vuex.Store({
    state: {
        // State properties
    },
    getters: {
        // Computed properties
    },
    mutations: {
        // Synchronous mutations
    },
    actions: {
        // Async actions
    },
    modules: {
        // Namespaced modules
    }
})
```

#### H5 API Functions

```javascript
import { $http } from '@/utils/http.js'

export function getUserInfo(params = {}) {
    return $http.get('/api/user/info', { params })
}

export function login(data) {
    return $http.post('/api/user/login', data)
}
```

#### H5 Mixins (Login Check Example)

```javascript
// mixins/authMixin.js
export default {
    methods: {
        checkLogin() {
            const token = uni.getStorageSync('token')
            if (!token) {
                uni.navigateTo({
                    url: '/pages/login/login'
                })
                return false
            }
            return true
        }
    }
}
```

#### H5 WebSocket Usage

```javascript
// api/index.js
export const wsManager = {
    connect() {
        uni.connectSocket({
            url: 'wss://example.com/ws'
        })
    },
    onMessage(callback) {
        uni.onSocketMessage(callback)
    },
    sendMessage(data) {
        uni.sendSocketMessage({ data })
    }
}
```

#### H5 Imports Order
1. Vue core imports
2. Vue ecosystem (vuex, vue-router)
3. Third-party libraries
4. Custom components
5. Custom utils/stores
6. API imports

```javascript
import Vue from 'vue'
import { mapState } from 'vuex'
import { $http } from '@/utils/http.js'
import CustomHeader from '@/components/header/index.vue'
import { getUserInfo } from '@/api/user.js'
```
