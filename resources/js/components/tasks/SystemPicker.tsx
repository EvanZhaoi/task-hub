import { usePage } from '@inertiajs/react';
import { Monitor } from 'lucide-react';
import { useState } from 'react';
import { OptionPicker, type Option } from '@/components/common/OptionPicker';

type SystemOption = Option & { disabled: boolean };
type Props = { value: string; onChange?: (next: string) => void };

export function SystemPicker({ value, onChange }: Props) {
    const { systems } = usePage<{ systems: SystemOption[] }>().props;
    const [filter, setFilter] = useState(value);
    // 发布只能选启用系统；查询时允许找回历史、停用和未关联记录。
    const options = [
        ...(!onChange ? [{ value: '', label: '全部系统' }] : []),
        { value: 'NEW', label: '新系统开发' },
        { value: 'OTHER', label: '其他（无关联系统）' },
        ...(!onChange ? [{ value: 'UNSET', label: '未设置' }] : []),
        ...systems
            .filter((item) => !onChange || !item.disabled)
            .map((item) => ({
                ...item,
                label: item.label + (item.disabled ? '（已停用）' : ''),
            })),
    ];
    return (
        <OptionPicker
            label="关联系统"
            name="system"
            prefix={!onChange}
            search="搜索系统名称"
            placeholder="选择关联系统"
            options={options}
            value={onChange ? value : filter}
            onChange={onChange ?? setFilter}
        />
    );
}

export function SystemLabel({ name }: { name: string }) {
    return (
        <span
            className="inline-flex min-w-0 max-w-full items-center gap-1 text-xs text-[#6e6e80]"
            title={'关联系统：' + name}
        >
            <Monitor className="size-3.5 shrink-0" />
            <span className="truncate">{name}</span>
        </span>
    );
}
