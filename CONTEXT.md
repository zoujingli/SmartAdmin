# SmartAdmin 领域上下文

SmartAdmin 按控制范围与业务能力分成七个顶层组件。组件名称描述发布和运行职责，代码目录、Composer 包、身份域和接口前缀必须与本表保持一致。

## 术语

**顶层组件**：可独立声明 Composer 身份、Provider 和发布属性的插件包。当前顶层组件共有 Library、Platform、System、Project、Smart、Agent 和 Builder。

**模块**：一个顶层组件内部拥有明确业务目标、数据归属和公开合同的能力集合。模块可以跨越 Controller、Service、Mapper、Model、Support 和前端资源目录，但只由一个组件拥有。

**插件**：通过 `plugin.json` 被发现、装配、安装或打包的顶层组件。插件负责自己的菜单、权限、资源根和组件元数据。

**组件手册**：面向开发者说明职责、命令、合同和验收的 `readme.md` 与 `doc/` 文档。

**领域上下文**：面向 AI 说明领域术语、概念关系和边界的 `context.md`。领域上下文不记录实现步骤。

## 模块

**Library（共享底座组件）**

提供认证、权限、租户、数据范围、日志、统一响应、插件生命周期、命令输出和发布恢复能力。Library 不拥有平台用户、客户组织或具体业务流程。

**Platform（平台控制端）**

面向平台运营人员，负责平台用户、客户租户、平台菜单与权限、平台文件、审计、公告、调度和运行参数。Platform 身份属于平台域，`tenant_id` 固定为 0。

**System（客户系统端）**

面向单个客户的系统管理员，负责该客户的用户、组织、岗位、角色、数据范围、清单菜单、系统展示配置和客户文件。System 身份必须绑定正数 `tenant_id`，并为 Project、Smart 等业务模块提供统一登录与授权主体。

**Project（项目业务端）**

负责项目、产品、版本、需求、任务、缺陷、工时、售后和钉钉协作等业务流程。Project 不创建独立账号，复用当前客户的 System 身份与权限链。

**Smart（智能通道）**

负责模型通道配置、候选内容生成和分析任务。Smart 只能返回候选结果，人工确认后由业务模块保存、发布或改变状态。

**Agent（Agent 运行时）**

负责 Agent 会话、任务、执行、步骤、事件、审计、人工确认和 MCP/OAuth。Agent 工具默认只读，业务写入仍由原业务模块完成。

**Builder（构建发布组件）**

负责源码和 CI 阶段的 Phar 收集、AST 加固、SFX 合并、发布快照和发布审计。Builder 不提供运行期业务能力。

## 身份域

| 模块 | 身份域 | 数据范围 | 登录入口 |
| --- | --- | --- | --- |
| Platform | `platform` | 平台共享数据，`tenant_id=0` | `/platform/login` |
| System | `system` | 当前客户数据，`tenant_id>0` | `/system/login` |
| Project / Smart / Agent | `system` | 复用当前客户身份 | 使用 System 会话 |
| Library / Builder | `none` | 不拥有业务身份 | 不提供业务登录入口 |

## 边界规则

- Platform 可以治理客户和平台资源，但不能替代客户 System 身份执行客户业务。
- System 只能在当前客户范围内授权和操作，不能读取 Platform 的平台共享数据。
- Project、Smart 通过公开的 System 身份、权限和租户接口接入，不把业务引用写入 Platform。
- Agent 通过 System 身份和权限链运行，MCP/OAuth 凭据与连接状态按公共协议数据归属管理。
- Builder 只消费明确的构建输入，不依赖运行期业务模块。
- Library 只提供通用机制。需要业务实现时由 Library 定义接口，具体适配器由 Platform 或应用组件通过 Provider 绑定。
- 同类机制只保留一个权威实现。命令输出、工作区凭据、前端发布、数据库表名与结构差异处理、项目活动写入和测试历史查询的归属见[代码目录与分层标准](docs/架构设计/代码目录与分层标准.md)。
- 顶层组件、目录与分层的权威规则见 [代码目录与分层标准](docs/架构设计/代码目录与分层标准.md)。
