
状态：`proposed`


## 目标业务链

```text
产品
  → 功能点
  → 需求评审
  → 主任务
  → 子任务
  → 测试执行
  → 子任务验收
  → 主任务完成
  → 采购/发布门禁
  → 版本发布（选择功能点）
  → 售后反馈
  → 新需求 / Bug / 任务
```

版本不参与日常执行流程。版本是一次发布时选择功能点、固化发布范围和发布事实的容器；设备和软件共用同一套版本发布机制。采购是版本发布前置分支，售后是发布后的服务分支。采购、售后和 Bug 不复用任务状态机。

## 领域对象和数据归属

| 对象 | 数据归属 | 关键关系 | 状态事实 |
| --- | --- | --- | --- |
| 产品 | 产品主数据、负责人、标准物料规则 | `product 1:N feature` | `work_status` 由功能点汇总 |
| 版本 | 发布时选择功能修订的发布容器、发布人和门禁策略 | `version 1:N release_scope`、`version 1:N release_record` | 只有草稿、已发布、已取消，不参与日常执行状态；撤回后仍显示已发布 |
| 功能点 | 产品下独立交付单元，可形成多个修订并被版本发布选择 | `feature 1:N feature_revision`、`feature 1:N task` | `work_status` 由任务汇总 |
| 功能修订 | 功能点某次实质变更的不可变范围，锁定本次任务集合 | `feature_revision 1:N revision_task` | 草稿、可发布、已使用 |
| 需求 | 原始意图、评审人、不可变原始/执行版本 | `requirement N:N task` | 需求评审状态 |
| BOM 修订 | 产品可复用的物料清单修订 | `product 1:N bom_revision`、`version N:1 bom_revision` | 草稿、提审、驳回、通过、废止 |
| 主任务 | 完整执行目标、验收标准和计划 | `task 1:N subtask/test_case` | 发布状态与执行状态分离 |
| 子任务 | 执行内容、执行人、提交和验收事实 | `subtask 1:N acceptance_snapshot` | 待处理、进行中、待验收、返工、完成 |
| 测试用例 | 应如何验证的定义 | `test_case 1:N test_execution` | 默认必测；可选用例不阻断发布 |
| 测试执行 | 一次实际执行、环境、证据和结果 | `execution N:1 test_case` | 通过、失败、阻塞、豁免 |
| 验收快照 | 提交验收时冻结的事实 | `snapshot 1:N acceptance_record` | 快照不可修改 |
| Bug | 独立质量问题和复测过程 | 可关联任务/子任务/用例/版本 | Bug 自己闭环；`blocker` 只参与版本发布门禁 |
| 售后工单 | 客户问题、跟进、客户确认 | `after_sale 1:N relation` | 待响应、处理中、待客户确认、已闭环 |

## 数据库调整方案


### 版本发布门禁

在 `project_product_version` 增加：

| 字段 | 类型 | 说明 |
| --- | --- | --- |
| `release_gate_policy` | varchar | `none`、`bom_approved`；`material_received` 仅作为后续采购到货能力预留，不参与本期发布判断 |
| `release_gate_snapshot_id` | bigint | 当前版本配置采用的 BOM 修订 ID；同一已审核 BOM 可被多个版本引用 |
| `release_blocked_reason` | text | 最近一次门禁失败原因摘要 |
| `release_note` | text | 发布说明 |
| `released_by` | bigint | 实际发布人 |
| `release_checked_at` | timestamp | 最近一次门禁检查时间 |
| `current_release_id` | bigint | 当前发布记录 ID；撤回后仍指向已撤回记录 |

发布时只检查本次选择的功能修订及其冻结任务集合，顺序为：功能点修订、必需任务、子任务、测试用例、验收记录、发布阻断 Bug、采购/BOM 门禁和可选客户验收。版本本身不参与日常进度汇总。一次发布必须选择一个或多个完整功能点修订；修订下默认所有任务为必需任务，明确标记为可选的任务不阻断版本发布。失败返回结构化原因列表，不能只返回“版本未完成”。

新增 `project_product_version_release` 发布记录表：

```text
id, tenant_id, version_id, release_no, status,
feature_scope_snapshot, task_scope_snapshot, bom_revision_id,
gate_snapshot, release_note, released_by, released_at,
withdrawn_by, withdrawn_at, withdraw_reason, created_at
```

约束：

- 每次发布成功新增一条发布记录，`release_no` 在版本内递增。
- 发布记录状态为 `published` 或 `withdrawn`；撤回只关闭当前发布记录，不覆盖历史记录。
- 版本发布范围、功能修订、任务集合、BOM、门禁结果和发布说明都在发布记录中冻结。
- 撤回后原版本范围仍不可编辑；修复或新增范围必须创建新的 patch/minor 版本。
- 同一产品下版本号永久唯一，撤回版本也不能复用版本号。

版本状态只有 `draft`、`published`、`cancelled`。发布记录状态只有 `published`、`withdrawn`；版本成功发布后即保持 `published`，撤回只关闭当前发布记录，不能把版本改回草稿。

新增 `project_product_feature_revision` 功能修订表：

```text
id, tenant_id, product_id, feature_id, revision_no,
name_snapshot, description_snapshot, change_reason,
status, created_by, created_at
```

新增 `project_product_feature_revision_task` 修订任务范围表：

```text
id, tenant_id, feature_revision_id, task_id,
task_title_snapshot, task_required, task_revision_snapshot,
created_at
```

新增 `project_requirement_task` 需求—任务关系表：

```text
id, tenant_id, requirement_id, task_id,
relation_type, is_primary, execution_revision_id,
linked_at, unlinked_at, unlinked_reason, created_by, created_at
```

一条需求可以关联多个主任务，一个主任务也可以合并多个需求；关系表记录关联时采用的执行方案版本。需求和任务正文各自独立，关系变更不覆盖双方内容。

需求状态增加 `partially_task_generated`（部分关联任务）：用户生成任务时未确认“完成需求拆解”即使用该状态；用户明确完成拆解后进入 `task_generated`。任务取消或解除关系不自动回退需求审批结论。

一个主任务必须且只能有一个 `is_primary=1` 的主需求，可以有多个补充需求；独立任务没有需求关系。已开始执行或已有验收/测试事实的关系不可解除，未执行关系解除必须留审计。

一次从需求生成多个任务必须原子提交任务、需求关系和主/补充需求标记；任一项失败整体回滚。主任务已有执行事实后禁止更换主需求，未执行任务可以调整主需求但必须留审计。

新增 `project_product_version_feature` 发布范围表：

```text
id, tenant_id, version_id, feature_id, feature_revision_id,
feature_name_snapshot, feature_description_snapshot,
feature_revision_snapshot, selected_by, selected_at,
created_at
```

同一版本下功能点唯一；每次发布都选择一个功能修订并冻结功能点名称、说明、修订号和任务集合。功能点属于产品，可以被多个版本选择；已发布版本的范围不能修改。功能点发生实质变更时必须新增修订，不能覆盖已使用修订。

### 版本级 BOM

新增 `project_product_bom_revision`：

```text
id, tenant_id, product_id, revision_no,
required, status, title, content, attachments,
owner_account_id, reviewer_account_id,
submitted_at, reviewed_at, approved_at, reject_reason,
created_by, updated_by, created_at, updated_at
```

约束：

- BOM 修订归属于产品，不绑定单个版本；同一已审核 BOM 可以被多个版本复用。
- 同一租户、产品下 `revision_no` 唯一。
- BOM 为可选发布门禁；版本发布时可以不选择 BOM，也可以选择一份已审核 BOM。
- 只有审核通过的修订可以被版本引用；已被版本引用的修订不可覆盖，变更必须创建新修订。
- 产品级采购/BOM 字段在开发期重建基线时移除，新的发布逻辑只读取版本实际引用的 BOM；未选择 BOM 时不产生采购门禁。
- 已被版本引用的旧 BOM 永久有效；新版本可以继续引用旧 BOM，也可以选择更高修订。

新增 `project_product_bom_item`：

```text
id, tenant_id, bom_revision_id, item_code, item_name,
specification, unit, quantity, supplier_name, lead_days,
remark, sort, created_at, updated_at
```

同一 BOM 下 `item_code` 唯一，物料变更通过新修订完成，不能覆盖已经审核的 BOM。

### 测试执行记录

新增 `project_task_test_execution`：

```text
id, tenant_id, test_case_id, task_id, subtask_id, run_no,
result, actual_result, environment, evidence,
executor_account_id, executed_at, created_by, created_at
```

约束：

- 同一用例的 `run_no` 唯一且递增。
- `result` 只能是 `passed`、`failed`、`blocked`、`waived`。
- 用例定义保留在 `project_task_test_case`，执行事实只写执行表。
- `result/executed_by/executed_at` 等执行结果字段迁移到执行记录表，测试用例只保留定义和 `required`。

在 `project_task_test_case` 增加：

```text
required tinyint default 1
```

必测用例必须通过，或由具备独立豁免权限的验收/质量角色填写原因和依据后豁免；可选用例及其专项执行不阻断版本发布。

### 验收记录

新增 `project_task_acceptance_record`：

```text
id, tenant_id, task_id, subtask_id, snapshot_id, round_no,
result, content, assets, actor_account_id, acted_at, created_at
```

约束：

- 同一快照的 `round_no` 唯一。
- 通过或驳回都追加记录，不修改快照。
- 子任务通过必须引用当前验收快照。
- 主任务完成由当前子任务验收结果和直属测试用例确认结果共同派生。

### 客户验收记录

新增 `project_product_release_customer_acceptance`：

```text
id, tenant_id, release_id, customer_id, contact_id,
result, content, assets, actor_name, acted_at,
created_by, created_at
```

同一发布可以有多个客户验收记录。客户验收默认不阻断内部发布；产品或版本策略启用后，发布门禁必须存在对应客户的通过记录。客户验收不复用售后工单确认。

### Bug 发布追溯

在 `project_bug` 增加：

```text
release_id, release_no, release_scope_snapshot,
release_blocker, blocker_confirmed_by, blocker_confirmed_at
```

Bug 创建自测试失败时自动带入任务、子任务、测试用例、功能修订和发现时的发布批次快照；是否属于发布阻断由质量角色确认。已发布版本 Bug 的修复任务必须进入新功能修订和新版本，关闭 Bug 不修改原发布记录。

### 售后关系增强

在 `project_after_sale_relation` 增加：

| 字段 | 说明 |
| --- | --- |
| `relation_role` | `source`、`derived`、`conversion` |
| `conversion_id` | 转换事务标识 |
| `entity_status_snapshot` | 建立关系时的目标状态快照 |
| `resolved_at` | 关系完成时间 |

`conversion_key` 继续按租户唯一。同一售后工单可以分别转需求、任务和 Bug；每类转换独立幂等，关系记录直接/派生角色和目标状态快照，不能反向改写售后或研发状态。

## 状态和门禁合同

### 需求

```text
draft
  → candidate_pool
  → pending_execution
  → pending_leader
  → approved
  → partially_task_generated
  → task_generated
```

初审驳回回到 `returned`，终审驳回回到 `pending_execution`。原始需求版本和执行方案版本只新增、不覆盖；版本变化必须由用户选择一个或多个已关联任务分别应用。任务关联部分完成时进入 `partially_task_generated`，全部应关联范围完成后才进入 `task_generated`。

### 任务

```text
草稿 → 已发布 → 待处理 → 进行中 → 待验收 → 已完成
                                      ↘ 已取消
```

主任务不能通过普通编辑直接完成。完成条件为：所有当前子任务验收通过、所有主任务直属用例已确认、任务计划事实完整、没有发布阻断 Bug。

### 售后

```text
待响应 → 处理中 → 待客户确认 → 已闭环
             ↑          ↓
             └── 客户不认可 ──┘
```

普通闭环必须客户确认；客户不认可回到处理中。强制闭环、转派和流程纠偏属于主管动作，强制闭环必须填写原因；普通跟进人只能执行自己责任范围内的响应和处理动作。

## 权限和事务规则

- 产品负责人维护产品、功能修订和版本配置；版本发布和撤回需要独立权限。
- 需求提出人维护草稿，初审人负责入池/初审，终审人负责执行方案终审，三者可以是不同账号。
- 测试/验收角色执行测试和子任务验收；测试豁免、发布阻断确认、客户验收分别使用独立权限。
- 采购专员维护 BOM 草稿并提审，采购审核人独立审核，版本发布人不能代替采购审核。
- 独立授权动作至少包括：版本发布、版本撤回、子任务验收、测试豁免、Bug 发布阻断确认、BOM 审核、客户验收。
- 所有跨表写入必须在同一租户、同一父链和同一事务内校验。
- 状态动作先锁定 Bug、任务、子任务、用例，再锁定功能、版本和产品，保持现有锁序。
- 版本发布前重新锁定并校验功能修订、任务、用例、Bug、BOM 和客户门禁；任一事实变化即拒绝并要求刷新。
- 所有状态动作保存操作人、时间、前后状态、原因、证据和关联快照；撤回、豁免和强制闭环必须填写原因。
- 核心状态、快照和验收记录同步提交；状态提交后直接发送通知、钉钉待办和责任提醒，发送失败记录失败日志并支持后续重试，不引入 Outbox。
- 核心状态实时查询；通知、报表索引和统计缓存在提交后刷新，刷新失败可以按事实重建。
- 报表按发布记录、功能修订、任务、测试和验收事实统计；撤回发布不删除历史统计。
- 关联关系不会自动改变来源对象状态。
- AI 只能返回候选内容、差异和风险提示，人工确认后才能保存或进入流程。

## 实施阶段和验收标准

### P0：合同与门禁

- 新增发布门禁策略模块。
- 版本发布接口返回结构化 `gates`。
- 发布失败能明确指出具体未完成对象。
- 版本状态收敛为草稿、已发布、已取消；发布范围来自功能修订，不直接读取功能点当前内容。
- 版本发布成功后状态保持已发布；撤回只更新发布记录为 withdrawn，不回退任务、Bug、功能修订或版本状态。

### P1：版本 BOM

- 新增 BOM 修订和物料明细表。
- 版本发布支持 `none/bom_approved`；订单和到货状态只预留字段与接口，本期不作为发布门禁。
- 产品级旧采购字段不再作为业务来源，BOM 修订和版本引用关系是唯一事实。
- 发布时冻结本次选择的功能点集合和对应门禁结果。
- 已发布功能点仍可继续开发，但新增或修复内容必须进入后续补丁/次版本；历史发布范围和快照不变。

### P2：测试与验收

- 新增测试执行和验收记录表。
- 测试执行支持环境、实际结果和证据。
- 验收通过和驳回均保留不可变记录。

### P3：质量和售后回流

- `blocker` 纳入版本发布门禁，不阻断普通任务验收。
- 售后转换关系增加角色、幂等键和状态快照。
- 转换失败时整体回滚，不留下半成品关系。

### P4：前端和发布验证

- 版本详情展示全部门禁及阻断原因。
- 测试页面补充执行记录和证据入口。
- 更新接口参考、API_CASE、插件清单和 release v3 快照。
- 开发版本允许重构 API 和字段；路由可以保留，但响应以新模型为准，前端、接口参考和 API_CASE 同步更新。


## 暂不实施的内容

- 不立即拆分 Composer 插件。
- 开发期重建基线时删除废弃的任务/功能点版本归属字段、历史整体验收字段和产品级 BOM 业务字段；发布快照只保留新模型需要的字段。
- 不改变现有路由、权限码和前端入口。
- 不把采购订单和仓储入库一次性扩展成完整 ERP；先完成 BOM 审核和版本发布门禁，订单/到货在后续阶段接入。

## 第一轮需求确认记录

- 版本不进入日常执行流程；版本发布时选择功能修订，设备和软件共用版本机制。
- 采购本期只实现版本 BOM 修订与审核，订单和到货预留接口。
- 需求可选，功能点必选；允许独立任务；需求与主任务为 N:N。
- 内部验收是必需门禁，客户验收是独立可选流程。
- 必测用例必须通过或由授权角色豁免；失败和阻塞阻断版本发布。
- 显式发布阻断 Bug 阻断版本，不阻断普通任务验收；P0/P1 默认建议标记阻断。
- 售后转换后仍保持独立，客户确认或主管强制闭环后才关闭。
- 已发布版本只读，修复和新增范围进入新的补丁或次版本。
- 版本人工填写版本号，并选择 `major`、`minor` 或 `patch` 发布类型；同一产品下版本号必须唯一。
- 已审核 BOM 为可复用资产；版本发布时可选择一份 BOM，也可明确选择“不使用 BOM”。
- 功能点实质变更生成新的功能修订；版本发布选择功能修订并冻结其必需任务集合。
- 默认所有修订任务为必需任务，明确标记为可选的任务不阻断版本发布。
- 只有具备独立豁免权限的验收/质量角色可以豁免必测用例，必须填写原因和依据。
- 客户验收不阻断内部版本发布，但可由产品或版本策略额外启用。
- 发布成功后允许撤回；撤回新增发布记录状态，不修改版本范围、不覆盖历史发布记录。
- 发布记录必须冻结功能修订集合、任务集合、BOM、门禁结果、发布人、发布时间和撤回原因。
- 功能修订、任务范围、验收口径或功能说明发生实质变化时，由用户明确创建新功能修订。
- 可选任务及其专项测试不参与本次版本门禁；公共回归用例仍按发布范围策略执行。
- 生成任务时必须明确是否完成需求拆解；未确认时需求为部分关联任务。
- 同一需求批量生成多个任务必须原子提交；主任务已有执行事实后不可更换主需求。
- BOM 审核独立于版本发布；旧的已审核 BOM 永久有效，可被多个版本复用。
- 产品默认不要求 BOM；产品或版本明确选择 BOM 门禁后才检查审核通过。
- 售后普通闭环必须客户确认，客户不认可回处理中；主管强制闭环必须填写原因。
- 同一售后工单可分别转需求、任务和 Bug，各转换独立幂等。

## 最终上线验收口径

上线验收分为四条闭环：

1. **需求决策闭环**：草稿、初审、终审、执行方案版本、N:N 任务关联、部分关联任务和拆解完成事实可追溯。
2. **版本发布闭环**：功能修订、任务集合、测试/验收、BOM、客户门禁、发布记录、撤回和版本号唯一性可验证。
3. **质量回流闭环**：测试执行重试、证据、Bug 发布批次追溯、发布阻断确认、修复任务进入新版本可验证。
4. **售后服务闭环**：响应、处理、客户确认、客户拒绝回处理、强制闭环和需求/任务/Bug 独立转换可验证。

每条闭环必须覆盖权限、并发、审计、租户隔离、直接通知失败记录、System 文件引用和 fresh MySQL 干净快照恢复。

## 第二轮和第三轮需求确认记录

- 版本仍归属于产品；功能点归属于产品，可被多个版本重复选择。
- 一次发布选择多个完整功能修订；每个修订默认纳入全部必需任务。
- 功能点实质变更时由用户明确创建新修订，修订提交后任务集合不可变。
- 版本只有草稿、已发布、已取消；发布成功后允许撤回并重新发布，但版本配置和已发布范围仍只读。
- 每次发布新增独立发布记录，记录功能修订、任务集合、BOM、门禁结果、发布人、时间和撤回原因。
- 同一产品版本号永久唯一，撤回版本号不能复用；修复和新增范围进入新的 patch/minor 版本。
- 主任务只归属功能点，版本关联通过功能修订和发布记录表达；旧版本归属字段移除，不再参与判断。
- 需求与主任务为 N:N；需求草稿可无产品/功能点，进入评审或生成任务前必须补齐产品和功能点。
- 可选任务及其专项测试不参与版本门禁；公共回归用例按发布策略执行。
- 客户验收独立建模，同一发布可有多个客户确认；默认不阻断发布，可由产品或版本策略启用。
- 撤回必须填写原因、操作人和时间，保留范围和门禁快照，不回退任务和 Bug 状态。

## 第十轮需求确认记录

- 核心状态提交后直接发送通知和钉钉待办；不引入 Outbox，发送失败记录日志并支持重试。
- 发布、验收、BOM 审核和售后责任节点继续接入钉钉；外部动作打开和提交前都刷新最新状态。
- 开发版本允许重构 API 和字段；路由可保留，响应按新模型同步前端和接口文档。
- 报表按发布记录、功能修订、任务、测试和验收事实统计，撤回不删除历史统计。
- 测试、验收、Bug 和客户验收证据统一引用 System 文件表。
- 核心状态实时查询，通知、报表索引和统计缓存提交后刷新，失败可按事实重建。
- 上线验收覆盖需求决策、版本发布、质量回流、售后服务四条闭环，并覆盖权限、并发、审计、租户隔离和 MySQL 快照。
