import { Link, useForm, usePage } from '@inertiajs/react';
import { ChevronDown, LogOut, Monitor, Settings2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogFooter } from '@/components/ui/dialog';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { UserAvatar } from '@/components/common/UserAvatar';
import type { SharedPageProps } from '@/types/page';
import { csrfToken } from '@/utils/csrf';
import { formatDepartmentName } from '@/utils/personnel';

const item =
    'flex w-full cursor-pointer items-center gap-2.5 rounded-md px-3 py-2 text-sm text-[#374151] hover:bg-[#f3f4f6]';

export function AccountMenu() {
    const { auth } = usePage<SharedPageProps>().props;
    const user = auth?.user;
    const name = user?.siteUser?.displayName || user?.displayName || user?.employeeNo || '未识别用户';
    const department = formatDepartmentName(user?.siteUser?.departmentName ?? user?.departmentName) || '未同步部门';
    const [menu, setMenu] = useState(false);
    const [settings, setSettings] = useState(false);
    const form = useForm({ enabled: !!auth?.developer });
    return (
        <>
            <Popover open={menu} onOpenChange={setMenu}>
                <PopoverTrigger asChild>
                    <button
                        type="button"
                        aria-label="个人菜单"
                        className="flex min-w-0 cursor-pointer items-center gap-2 rounded-lg p-1 hover:bg-[#f8f8fa]"
                    >
                        <UserAvatar
                            avatarId={user?.siteUser?.avatarId}
                            displayName={name}
                            employeeNo={user?.employeeNo}
                            size="md"
                        />
                        <span className="hidden min-w-0 text-left md:block">
                            <span className="flex items-center gap-2 text-sm font-medium">
                                <span className="max-w-36 truncate">{name}</span>
                                {auth?.developer && (
                                    <span className="rounded bg-[#f5f3ff] px-1.5 py-0.5 text-xs text-[#5e6ad2]">
                                        开发人员
                                    </span>
                                )}
                            </span>
                            <span className="block max-w-52 truncate text-xs text-[#6e6e80]" title={department}>
                                {department}
                                {auth?.roles?.length ? ' · ' + auth.roles.join(' / ') : ''}
                            </span>
                        </span>
                        <ChevronDown className="hidden size-4 text-[#818797] sm:block" />
                    </button>
                </PopoverTrigger>
                <PopoverContent align="end" className="w-44 p-1">
                    <button
                        className={item}
                        type="button"
                        onClick={() => {
                            setMenu(false);
                            form.clearErrors();
                            form.setData('enabled', !!auth?.developer);
                            setSettings(true);
                        }}
                    >
                        <Settings2 size={16} />
                        个人设置
                    </button>
                    <Link className={item} href="/systems" onClick={() => setMenu(false)}>
                        <Monitor size={16} />
                        系统目录
                    </Link>
                    {/* 退出保留原生提交，让 SSO 在浏览器顶层跳转。 */}
                    <form action="/logout" method="POST" className="mt-1 border-t border-[#eeeef2] pt-1">
                        <input name="_token" type="hidden" value={csrfToken()} />
                        <button type="submit" className={item}>
                            <LogOut size={16} />
                            退出登录
                        </button>
                    </form>
                </PopoverContent>
            </Popover>
            <Dialog open={settings} onOpenChange={setSettings}>
                <DialogContent className="max-w-md">
                    <DialogTitle>个人设置</DialogTitle>
                    <DialogDescription className="mt-1">
                        {name} · {department}
                    </DialogDescription>
                    <div className="mt-5 flex items-center justify-between border-t border-[#eeeef2] pt-5">
                        <span className="text-sm font-medium">我是开发人员</span>
                        <button
                            aria-label="我是开发人员"
                            type="button"
                            role="switch"
                            aria-checked={form.data.enabled}
                            onClick={() => form.setData('enabled', !form.data.enabled)}
                            className="h-6 w-11 cursor-pointer rounded-full bg-[#c4c9d3] p-0.5 transition-colors aria-checked:bg-[#5e6ad2]"
                        >
                            <span
                                className={
                                    'block size-5 rounded-full bg-white shadow-sm transition-transform ' +
                                    (form.data.enabled ? 'translate-x-5' : '')
                                }
                            />
                        </button>
                    </div>
                    <p className="mt-2 text-sm leading-6 text-[#6e6e80]">
                        开启后显示开发人员标识，并接收新发布的开发招标邮件。关闭后仍可投标。
                    </p>
                    {form.errors.enabled && (
                        <p role="alert" className="mt-2 text-sm text-red-700">
                            {form.errors.enabled}
                        </p>
                    )}
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setSettings(false)}>
                            取消
                        </Button>
                        <Button
                            disabled={form.processing}
                            onClick={() =>
                                form.put('/settings/developer', {
                                    preserveScroll: true,
                                    onSuccess: () => setSettings(false),
                                })
                            }
                        >
                            保存
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
