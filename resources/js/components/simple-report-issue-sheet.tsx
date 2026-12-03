import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useT } from '@/lib/i18n';
import { store as storeIssue } from '@/routes/tenant/maintenance';

export type IssueProperty = {
    id: number;
    name: string;
    slug: string;
    units: Array<{ id: number; name: string }>;
};

type Props = {
    open: boolean;
    onClose: () => void;
    properties: IssueProperty[];
};

export function SimpleReportIssueSheet({ open, onClose, properties }: Props) {
    const t = useT();
    const [propertyId, setPropertyId] = useState(
        properties[0] ? String(properties[0].id) : '',
    );
    const [unitId, setUnitId] = useState('0');

    const form = useForm({
        property_id: propertyId,
        unit_id: '',
        description: '',
        priority: 'medium',
    });

    const units =
        properties.find((property) => String(property.id) === propertyId)
            ?.units ?? [];

    function submit(event: FormEvent) {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            unit_id: unitId === '0' ? '' : unitId,
        }));

        form.post(storeIssue().url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <ResponsiveOverlay
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    onClose();
                }
            }}
            title={t('sheet.report_issue')}
            description={t('sheet.report_issue_hint')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? 'Sending…'
                                : 'Report issue',
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-report-issue-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-report-issue-form"
                onSubmit={submit}
                className="grid gap-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="simple-issue-property">House</Label>
                    <Select
                        value={propertyId}
                        onValueChange={(value) => {
                            setPropertyId(value);
                            setUnitId('0');
                            form.setData('property_id', value);
                        }}
                    >
                        <SelectTrigger id="simple-issue-property">
                            <SelectValue placeholder="Pick a house…" />
                        </SelectTrigger>
                        <SelectContent>
                            {properties.map((property) => (
                                <SelectItem
                                    key={property.id}
                                    value={String(property.id)}
                                >
                                    {property.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.property_id} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="simple-issue-unit">Unit</Label>
                    <Select
                        value={unitId}
                        onValueChange={(value) => {
                            setUnitId(value);
                            form.setData('unit_id', value);
                        }}
                    >
                        <SelectTrigger id="simple-issue-unit">
                            <SelectValue placeholder="Whole house" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="0">Whole house</SelectItem>
                            {units.map((unit) => (
                                <SelectItem
                                    key={unit.id}
                                    value={String(unit.id)}
                                >
                                    {unit.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.unit_id} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="simple-issue-description">
                        What is wrong?
                    </Label>
                    <textarea
                        id="simple-issue-description"
                        value={form.data.description}
                        onChange={(event) =>
                            form.setData('description', event.target.value)
                        }
                        rows={4}
                        placeholder="Leaking kitchen tap, no water, broken door…"
                        className="flex min-h-24 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    />
                    <InputError message={form.errors.description} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="simple-issue-priority">Priority</Label>
                    <Select
                        value={form.data.priority}
                        onValueChange={(value) =>
                            form.setData('priority', value)
                        }
                    >
                        <SelectTrigger id="simple-issue-priority">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="low">Low</SelectItem>
                            <SelectItem value="medium">Medium</SelectItem>
                            <SelectItem value="high">High</SelectItem>
                            <SelectItem value="urgent">Urgent</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
