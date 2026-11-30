# 组件索引

SmartAdmin 由六个运行组件和一个构建组件组成。组件目录、依赖方向和三层职责以[代码目录与分层标准](../架构设计/代码目录与分层标准.md)为准。本页只提供组件入口，组件实现细节放在各组件 `doc/` 和 `readme.md`。

SmartAdmin 的后端组件按职责拆分。每个组件的源码、静态资源、手册和 Composer 元数据分别放在自己的目录中。

| 组件 | 职责 | 入口 |
| --- | --- | --- |
| [Library](Library/README.md) | 通用核心库和跨模块基础能力 | `plugin/Library` |
| [Platform](Platform/README.md) | 平台用户、客户、平台权限和平台运维 | `plugin/Platform` |
| [System](System/README.md) | 客户系统用户、组织、角色和系统配置 | `plugin/System` |
| [Builder](Builder/README.md) | Phar 收集、AST 加固、SFX 合并和发布审计 | `plugin/Builder` |

组件目录统一提供 `src/`、`stc/`、`doc/`、`composer.json`、`plugin.json`、`readme.md` 和 `context.md`。没有运行期页面或资源的组件仍保留空的 `stc/`，以保持目录契约一致。

组件职责摘要：

- Library 提供跨组件基础机制，不承载平台或客户业务。
- Platform 管理平台身份、客户和平台治理资源。
- System 管理客户用户、组织、角色和系统配置。
- Builder 只在源码或 CI 阶段构建发布包，不提供运行期业务路由。
