# System

System 是客户系统管理，负责一个客户内的用户、组织、角色、数据范围、权限和系统配置。身份域是 `system`，`tenant_id` 必须为正数。

## 目录

- `src/`：Controller 调度，Service 处理业务和数据，Model 映射表。Mapper 只由 Service 调用。
- `stc/`：页面、语言包、迁移和种子，由 `plugin.json` 声明。
- `doc/`：组件手册。
- `context.md`：给 AI 读的领域语言。
- `composer.json`：`extra.smart.role=system`，`identity=system`。

## 权限清单维护

角色授权节点来自 System、Project、Smart、Agent 等 `identity=system` 插件的 `plugin.json`。历史角色关系需要清理时，只在源码环境先执行 dry-run：

```bash
./bin/smart.php smart:system:role:clean-orphan-nodes --json
```

确认报告后再显式追加 `--apply`。命令只删除 `system_role_node` 中的孤立关系，不删除 `platform_node` 注册记录。

## 不能做什么

System 不读取平台共享数据，也不拥有 Project、Smart、Agent 的业务流程。平台用户、客户和平台 RBAC 属于 Platform。
