import { useForm, usePage } from '@inertiajs/react';
import { Monitor, Pencil, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { OptionPicker, type Option } from '@/components/common/OptionPicker';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogFooter } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import type { SharedPageProps } from '@/types/page';
import { formatDepartmentName } from '@/utils/personnel';

type System = {
    id: string;
    name: string;
    owner: string;
    ownerName: string;
    department: string | null;
    enabled: boolean;
    editable: boolean;
};
type DirectoryProps = {
    systems: System[];
    people: Option[];
    developers: { employee_no: string; display_name: string }[] | null;
};

export default function Directory({ systems, people, developers }: DirectoryProps) {
    const { flash } = usePage<SharedPageProps>().props;
    const [query, setQuery] = useState('');
    const [showDevelopers, setShowDevelopers] = useState(false);
    const [editing, setEditing] = useState<System | null>(null);
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', owner: '', enabled: true });
    const matches = (text: string) => text.toLowerCase().includes(query.trim().toLowerCase());
    const rows = systems.filter((s) => matches([s.name, s.ownerName, s.owner].join(' ')));
    const members = developers?.filter((d) => matches(d.display_name + ' ' + d.employee_no)) ?? [];
    // 目录暂时不可用时也保留原 Owner，允许停用旧系统。
    const options =
        editing && !people.some((p) => p.value === editing.owner)
            ? [{ label: editing.ownerName + ' · ' + editing.owner, value: editing.owner }, ...people]
            : people;

    function edit(row: System | null) {
        setEditing(row);
        form.clearErrors();
        form.setData({ name: row?.name ?? '', owner: row?.owner ?? '', enabled: row?.enabled ?? true });
        setOpen(true);
    }
    return (
        <AppLayout
            activeNav="systems"
            title="系统目录"
            actions={
                <>
                    {developers && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                setShowDevelopers(!showDevelopers);
                                setQuery('');
                            }}
                        >
                            {showDevelopers ? '返回系统列表' : '开发人员名单'}
                        </Button>
                    )}
                    {!showDevelopers && (
                        <Button onClick={() => edit(null)}>
                            <Plus size={16} className="mr-1" />
                            新增系统
                        </Button>
                    )}
                </>
            }
        >
            {flash?.success && (
                <p role="status" className="mb-4 text-sm text-emerald-700">
                    {flash.success}
                </p>
            )}
            <div className="mb-4 flex items-center justify-between gap-3">
                <div className="relative w-full max-w-md">
                    <Search className="absolute left-3 top-3 size-4 text-[#9ca3af]" />
                    <Input
                        type="search"
                        className="pl-9"
                        placeholder={showDevelopers ? '搜索姓名或工号' : '搜索系统名称、Owner 或工号'}
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                    />
                </div>
                <span className="shrink-0 text-sm text-[#6e6e80]">
                    {showDevelopers ? members.length + ' 人' : rows.length + ' 个系统'}
                </span>
            </div>
            <div className="divide-y divide-[#eeeef2] overflow-hidden rounded-lg border border-[#e5e7eb] bg-white text-sm shadow-sm">
                {showDevelopers ? (
                    members.map((person) => (
                        <div key={person.employee_no} className="flex justify-between px-5 py-4">
                            <span>{person.display_name}</span>
                            <span className="text-[#6e6e80]">{person.employee_no}</span>
                        </div>
                    ))
                ) : (
                    <>
                        <div className="hidden grid-cols-[2fr_1fr_1.5fr_5rem_2rem] gap-4 bg-[#fafafb] px-5 py-3 text-xs text-[#6e6e80] md:grid">
                            <span>系统名称</span>
                            <span>系统 Owner</span>
                            <span>Owner 所属部门</span>
                            <span>状态</span>
                            <span>操作</span>
                        </div>
                        {rows.map((row) => (
                            <div
                                key={row.id}
                                className="grid grid-cols-[1fr_auto] items-center gap-3 px-5 py-4 hover:bg-[#fbfbfe] md:grid-cols-[2fr_1fr_1.5fr_5rem_2rem] md:gap-4"
                            >
                                <span className="flex min-w-0 items-center gap-2 font-medium">
                                    <Monitor className="size-4 shrink-0 text-[#5e6ad2]" />
                                    <span className="truncate" title={row.name}>
                                        {row.name}
                                    </span>
                                </span>
                                <span className="min-w-0 truncate" title={row.owner}>
                                    {row.ownerName}
                                </span>
                                <span className="truncate text-[#6e6e80]" title={row.department ?? ''}>
                                    {formatDepartmentName(row.department) || '-'}
                                </span>
                                <span className={row.enabled ? 'text-emerald-700' : 'text-[#818797]'}>
                                    {row.enabled ? '已启用' : '已停用'}
                                </span>
                                {row.editable && (
                                    <Button
                                        title="编辑系统"
                                        aria-label={'编辑' + row.name}
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => edit(row)}
                                    >
                                        <Pencil size={16} />
                                    </Button>
                                )}
                            </div>
                        ))}
                    </>
                )}
                {!(showDevelopers ? members.length : rows.length) && (
                    <p className="py-12 text-center text-[#6e6e80]">
                        {query ? '未找到匹配记录' : showDevelopers ? '暂无开发人员登记' : '暂无系统'}
                    </p>
                )}
            </div>
            {/* Owner 下拉挂载在 body，避免外层焦点锁抢回搜索焦点；背景点击仍由遮罩拦截。 */}
            <Dialog modal={false} open={open} onOpenChange={setOpen}>
                <DialogContent
                    className="max-w-md"
                    // 切换 Owner 浮层或误点遮罩时，不丢弃已填写的系统信息。
                    onInteractOutside={(event) => event.preventDefault()}
                >
                    <DialogTitle>{editing ? '编辑系统' : '新增系统'}</DialogTitle>
                    <DialogDescription className="mt-1">停用的系统仅保留历史任务查询。</DialogDescription>
                    <form
                        className="mt-5 space-y-4 text-sm"
                        onSubmit={(event) => {
                            event.preventDefault();
                            const options = { preserveScroll: true, onSuccess: () => setOpen(false) };
                            if (editing) form.put('/systems/' + editing.id, options);
                            else form.post('/systems', options);
                        }}
                    >
                        <div className="space-y-2">
                            <label htmlFor="system-name">系统名称</label>
                            <Input
                                id="system-name"
                                maxLength={100}
                                placeholder="输入系统名称"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                            />
                            {form.errors.name && <p className="text-red-700">{form.errors.name}</p>}
                        </div>
                        <div className="space-y-2">
                            <div>系统 Owner</div>
                            <OptionPicker
                                label="系统 Owner"
                                search="搜索姓名或工号"
                                value={form.data.owner}
                                options={options}
                                onChange={(value) => form.setData('owner', value)}
                            />
                            {!people.length && <p className="text-amber-700">人员目录暂不可用，请稍后重试。</p>}
                            {form.errors.owner && <p className="text-red-700">{form.errors.owner}</p>}
                        </div>
                        {editing && (
                            <label className="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    className="size-4 accent-[#5e6ad2]"
                                    checked={form.data.enabled}
                                    onChange={(e) => form.setData('enabled', e.target.checked)}
                                />
                                启用系统
                            </label>
                        )}
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                                取消
                            </Button>
                            <Button disabled={form.processing} type="submit">
                                保存
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
