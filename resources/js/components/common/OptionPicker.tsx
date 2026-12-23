import { Check, ChevronDown, Search } from 'lucide-react';
import { useState } from 'react';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { cn } from '@/lib/utils';

export type Option = { value: string; label: string };
type Props = {
    label: string;
    options: Option[];
    value: string;
    onChange: (next: string) => void;
    name?: string;
    prefix?: boolean;
    search?: string;
    placeholder?: string;
};

// 搜索和普通选择共享焦点、选中态及键盘行为；不改变全局 Select。
export function OptionPicker({ label, options, value, onChange, name, prefix, search, placeholder }: Props) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const selected = options.find((item) => item.value === value);
    const matches = open ? options.filter((item) => item.label.toLowerCase().includes(query.trim().toLowerCase())) : [];
    function choose(next: string) {
        onChange(next);
        setOpen(false);
        setQuery('');
    }
    return (
        <>
            {name && <input type="hidden" name={name} value={value} />}
            <Popover
                // 不锁定外层表单，点击其他字段时只收起选项，不关闭父弹窗。
                modal={false}
                open={open}
                onOpenChange={(next) => {
                    setOpen(next);
                    setQuery('');
                }}
            >
                <PopoverTrigger asChild>
                    <button
                        type="button"
                        aria-label={label + '：' + (selected?.label ?? placeholder ?? '请选择')}
                        className="flex h-10 w-full min-w-0 cursor-pointer items-center gap-1 rounded-md border border-[#d9dce3] bg-white px-3 text-left text-sm text-[#374151] hover:border-[#a5adca] focus-visible:ring-2 focus-visible:ring-[#5e6ad2]/30 data-[state=open]:border-[#5e6ad2]"
                    >
                        {prefix && <span className="shrink-0 text-[#818797]">{label}：</span>}
                        <span
                            className={cn('min-w-0 flex-1 truncate', !selected && 'text-[#9ca3af]')}
                            title={selected?.label}
                        >
                            {selected?.label ?? placeholder ?? '请选择'}
                        </span>
                        <ChevronDown
                            className={cn('size-4 shrink-0 text-[#6e6e80] transition-transform', open && 'rotate-180')}
                        />
                    </button>
                </PopoverTrigger>
                <PopoverContent
                    sideOffset={5}
                    aria-label={label}
                    className="flex max-h-[min(20rem,var(--radix-popover-content-available-height))] w-[var(--radix-popover-trigger-width)] flex-col rounded-lg p-1 shadow-lg"
                    onKeyDown={(event) => {
                        if (event.nativeEvent.isComposing) return;
                        // 搜索框按回车只选择候选项，不触发外层发布或筛选表单。
                        if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
                            event.preventDefault();
                            if (matches[0]) choose(matches[0].value);
                        }
                        if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
                        event.preventDefault();
                        const buttons = Array.from(event.currentTarget.querySelectorAll('button'));
                        const index = buttons.indexOf(event.target as HTMLButtonElement);
                        const next = index + (event.key === 'ArrowDown' ? 1 : -1);
                        if (next < 0 && search) event.currentTarget.querySelector('input')?.focus();
                        else buttons[(next + buttons.length) % buttons.length]?.focus();
                    }}
                >
                    {search && (
                        <div className="mb-1 flex items-center gap-2 border-b border-[#eeeef2] px-2 py-2 text-sm">
                            <Search className="size-4 shrink-0 text-[#9ca3af]" />
                            <input
                                type="search"
                                aria-label={search}
                                placeholder={search}
                                className="min-w-0 flex-1 outline-none"
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                            />
                        </div>
                    )}
                    <div className="min-h-0 overflow-y-auto overscroll-contain">
                        {matches.map((item) => (
                            <button
                                type="button"
                                key={item.value}
                                title={item.label}
                                aria-pressed={item.value === value}
                                onClick={() => choose(item.value)}
                                className="flex w-full cursor-pointer items-center justify-between gap-2 rounded-md px-3 py-2 text-left text-sm text-[#374151] hover:bg-[#f3f4f6] focus-visible:bg-[#f3f4f6] focus-visible:outline-none aria-pressed:bg-[#f5f3ff] aria-pressed:font-medium aria-pressed:text-[#5e6ad2]"
                            >
                                <span className="truncate">{item.label}</span>
                                {item.value === value && <Check className="size-4 shrink-0" />}
                            </button>
                        ))}
                        {!matches.length && <div className="py-5 text-center text-sm text-[#6e6e80]">没有匹配结果</div>}
                    </div>
                </PopoverContent>
            </Popover>
        </>
    );
}
