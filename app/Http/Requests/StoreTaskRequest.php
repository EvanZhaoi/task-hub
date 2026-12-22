<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    /**
     * 判断当前请求是否允许执行发布任务校验。
     *
     * 当前登录校验由 EnsureSsoAuthenticated 中间件负责，因此这里返回 true。
     * 后续如果增加发布权限矩阵，可以在这里或专门的权限服务中补充角色判断。
     */
    public function authorize(): bool
    {
        // 路由已经经过 EnsureSsoAuthenticated，中间件负责确认用户已登录。
        // 这里先允许所有已登录用户发布任务；更细的角色权限后续再统一补权限矩阵。
        return true;
    }

    /**
     * 返回发布任务表单的后端校验规则。
     *
     * 前端校验只能改善体验，不能作为可信边界；真正写库前必须经过这些 Laravel 校验规则。
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // 发布方式决定任务进入 OPEN 招标，还是直接进入 ASSIGNED。
            'system' => ['required', 'string', 'regex:/^(NEW|OTHER|[1-9][0-9]{0,17})$/D'],
            'assignmentType' => ['required', 'string', Rule::in(['BIDDING', 'DIRECT'])],
            // 标题用于列表和详情首屏展示，限制长度与 schema.sql 中 task.title 一致。
            'title' => ['required', 'string', 'max:200'],
            // 描述由 Tiptap 以 HTML 字符串提交，Service 会在入库前执行后端白名单清洗。
            'description' => ['nullable', 'string', 'max:10000'],
            // 金额字段必须是 decimal 语义，后端用 numeric 校验，数据库用 DECIMAL(18,2) 保存。
            'budget' => ['required', 'numeric', 'min:0', 'max:9999999999999999.99'],
            // 期望交付日期只关心自然日，不能早于今天。
            'expectedDelivery' => ['required', 'date', 'after_or_equal:today'],
            // DIRECT 不经过招标，因此从 validated 数据中排除截止时间；BIDDING 必须提供未来时间。
            'biddingDeadline' => ['exclude_if:assignmentType,DIRECT', 'required', 'date', 'after:now'],
            // 枚举值必须和 database/schema.sql 的 CHECK 约束保持一致。
            'complexity' => ['required', 'string', Rule::in(['LOW', 'MEDIUM', 'HIGH'])],
            // 是否紧急是独立布尔值，不再使用 LOW、MEDIUM、HIGH 三级枚举。
            'isUrgent' => ['required', 'boolean'],
            // 影响范围描述任务成果预期覆盖的组织层级，不用于权限控制。
            'impactScope' => ['required', 'string', Rule::in(['DEPARTMENT', 'DIVISION', 'COMPANY'])],
            // 付款账号来自外部系统；前端只提交 ID，名称和部门由后端调用外部接口获取。
            'paymentAccountId' => ['required', 'string', 'max:64'],
            // 直接指派必须选择一个负责人；工号是否属于人员目录由 Service 再次校验。
            'ownerEmployeeNo' => [
                'exclude_unless:assignmentType,DIRECT',
                'required',
                'string',
                'max:32',
            ],
            // 协作成员为可选数组，distinct 先阻止同一个工号在请求中重复出现。
            'collaboratorEmployeeNos' => [
                'exclude_unless:assignmentType,DIRECT',
                'nullable',
                'array',
                'max:20',
            ],
            'collaboratorEmployeeNos.*' => ['required', 'string', 'max:32', 'distinct'],
            // 附件已经由外部上传接口生成 ID 和名称。
            // 前端提交结构为 attachments: [{ id, name }]，后端只保存必要字段，不保存总部完整响应。
            'attachments' => ['nullable', 'array', 'max:20'],
            'attachments.*.id' => ['required', 'string', 'max:128'],
            'attachments.*.name' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * 返回发布任务表单的中文校验提示。
     *
     * Laravel 默认校验消息是英文；这里按字段明确写中文，保证前端展示给用户的是中文提示。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'system.*' => '请选择关联系统、新系统开发或其他。',
            'assignmentType.required' => '请选择任务发布方式。',
            'assignmentType.string' => '任务发布方式格式不正确。',
            'assignmentType.in' => '任务发布方式只能选择招标任务或直接指派。',
            'title.required' => '请填写任务标题。',
            'title.string' => '任务标题必须是文本。',
            'title.max' => '任务标题不能超过 200 个字符。',
            'description.string' => '任务描述必须是文本。',
            'description.max' => '任务描述不能超过 10000 个字符。',
            'budget.required' => '请填写预算金额。',
            'budget.numeric' => '预算金额必须是数字。',
            'budget.min' => '预算金额不能小于 0。',
            'budget.max' => '预算金额过大，请检查后重新填写。',
            'expectedDelivery.required' => '请选择期望交付日期。',
            'expectedDelivery.date' => '期望交付日期格式不正确。',
            'expectedDelivery.after_or_equal' => '期望交付日期不能早于今天。',
            'biddingDeadline.required' => '请选择招标截止时间。',
            'biddingDeadline.date' => '招标截止时间格式不正确。',
            'biddingDeadline.after' => '招标截止时间必须晚于当前时间。',
            'complexity.required' => '请选择任务复杂度。',
            'complexity.string' => '任务复杂度格式不正确。',
            'complexity.in' => '任务复杂度只能选择简单、中等或复杂。',
            'isUrgent.required' => '请确认任务是否紧急。',
            'isUrgent.boolean' => '任务紧急标记格式不正确。',
            'impactScope.required' => '请选择任务影响范围。',
            'impactScope.string' => '任务影响范围格式不正确。',
            'impactScope.in' => '任务影响范围只能选择本部门、本 Division 或全公司。',
            'paymentAccountId.required' => '请选择付款账号。',
            'paymentAccountId.string' => '付款账号格式不正确。',
            'paymentAccountId.max' => '付款账号编码不能超过 64 个字符。',
            'ownerEmployeeNo.required' => '请选择任务负责人。',
            'ownerEmployeeNo.string' => '任务负责人工号格式不正确。',
            'ownerEmployeeNo.max' => '任务负责人工号不能超过 32 个字符。',
            'collaboratorEmployeeNos.array' => '协作成员数据格式不正确。',
            'collaboratorEmployeeNos.max' => '一个任务最多选择 20 名协作成员。',
            'collaboratorEmployeeNos.*.required' => '协作成员工号不能为空。',
            'collaboratorEmployeeNos.*.string' => '协作成员工号格式不正确。',
            'collaboratorEmployeeNos.*.max' => '协作成员工号不能超过 32 个字符。',
            'collaboratorEmployeeNos.*.distinct' => '同一名协作成员不能重复选择。',
            'attachments.array' => '附件数据格式不正确。',
            'attachments.max' => '一次最多上传 20 个附件。',
            'attachments.*.id.required' => '附件缺少文件 ID，请重新上传。',
            'attachments.*.id.string' => '附件文件 ID 格式不正确。',
            'attachments.*.id.max' => '附件文件 ID 不能超过 128 个字符。',
            'attachments.*.name.required' => '附件缺少文件名称，请重新上传。',
            'attachments.*.name.string' => '附件文件名称格式不正确。',
            'attachments.*.name.max' => '附件文件名称不能超过 255 个字符。',
        ];
    }

    /**
     * 解析发布任务表单中的附件引用。
     *
     * 前端选择文件后会先上传总部文件服务，再把总部返回的 id/name 放到 attachments。
     * 方法按 id 去重，避免同一附件重复写入 attachment_ref，同时保留第一次出现的文件名。
     *
     * @return list<array{id: string, name: string}>
     */
    public function attachments(): array
    {
        $attachments = $this->validated('attachments', []);

        if (! is_array($attachments)) {
            return [];
        }

        $uniqueAttachments = [];

        foreach ($attachments as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $id = trim((string) ($attachment['id'] ?? ''));
            $name = trim((string) ($attachment['name'] ?? ''));

            if ($id === '' || $name === '' || array_key_exists($id, $uniqueAttachments)) {
                continue;
            }

            $uniqueAttachments[$id] = [
                'id' => $id,
                'name' => $name,
            ];
        }

        return array_values($uniqueAttachments);
    }
}
