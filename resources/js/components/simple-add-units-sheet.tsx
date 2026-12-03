import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useT } from '@/lib/i18n';
import { bulkStore as bulkStoreUnits } from '@/routes/tenant/units';

export type SimpleUnitProperty = {
    id: number;
    name: string;
    slug: string;
};

type Draft = {
    name: string;
    rent_amount: string;
    rent_frequency: string;
};

const empty = (): Draft => ({
    name: '',
    rent_amount: '',
    rent_frequency: 'monthly',
});

type Props = {
    open: boolean;
    onClose: () => void;
    properties: SimpleUnitProperty[];
};

export function SimpleAddUnitsSheet({ open, onClose, properties }: Props) {
    const t = useT();
    const [propertyId, setPropertyId] = useState(
        properties[0] ? String(properties[0].id) : '',
    );
    const [pasteOpen, setPasteOpen] = useState(false);
    const [pasteText, setPasteText] = useState('');

    const form = useForm<{ units: Draft[] }>({
        units: [empty()],
    });

    const property = properties.find((item) => String(item.id) === propertyId);

    function update(index: number, field: keyof Draft, value: string) {
        form.setData(
            'units',
            form.data.units.map((unit, i) =>
                i === index ? { ...unit, [field]: value } : unit,
            ),
        );
    }

    function addRow() {
        form.setData('units', [...form.data.units, empty()]);
    }

    function removeRow(index: number) {
        if (form.data.units.length === 1) {
            return;
        }

        form.setData(
            'units',
            form.data.units.filter((_, i) => i !== index),
        );
    }

    function applyPaste() {
        const names = pasteText
            .split('\n')
            .map((line) => line.trim())
            .filter(Boolean);

        if (names.length === 0) {
            return;
        }

        form.setData(
            'units',
            names.map((name) => ({
                name,
                rent_amount: '',
                rent_frequency: 'monthly',
            })),
        );
        setPasteOpen(false);
        setPasteText('');
    }

    function submit(event: FormEvent) {
        event.preventDefault();

        if (!property) {
            return;
        }

        form.post(bulkStoreUnits(property.slug).url, {
            preserveScroll: true,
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
            title={t('sheet.add_units')}
            description={t('sheet.add_units_hint')}
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing
                                ? t('sheet.adding')
                                : t('sheet.add_units'),
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-add-units-form',
                            disabled:
                                form.processing ||
                                !property ||
                                form.data.units.every(
                                    (unit) => unit.name.trim() === '',
                                ),
                        },
                    ]}
                />
            }
        >
            {properties.length === 0 ? (
                <p className="py-8 text-center text-sm text-muted-foreground">
                    Add a house first, then its units.
                </p>
            ) : (
                <form
                    id="simple-add-units-form"
                    onSubmit={submit}
                    className="space-y-4 pb-4"
                >
                    {properties.length > 1 && (
                        <div className="grid gap-2">
                            <Label>House</Label>
                            <Select
                                value={propertyId}
                                onValueChange={setPropertyId}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Choose a house" />
                                </SelectTrigger>
                                <SelectContent>
                                    {properties.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={String(item.id)}
                                        >
                                            {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    )}

                    <div className="space-y-3">
                        {form.data.units.map((unit, index) => (
                            <div
                                key={index}
                                className="grid gap-2 rounded-lg border border-border p-3 sm:grid-cols-[1fr_130px_40px]"
                            >
                                <div className="grid gap-1">
                                    <Label className="text-xs">Unit name</Label>
                                    <Input
                                        value={unit.name}
                                        onChange={(event) =>
                                            update(
                                                index,
                                                'name',
                                                event.target.value,
                                            )
                                        }
                                        placeholder={`A-${index + 1}`}
                                    />
                                    <InputError
                                        message={
                                            form.errors[
                                                `units.${index}.name` as keyof typeof form.errors
                                            ]
                                        }
                                    />
                                </div>
                                <div className="grid gap-1">
                                    <Label className="text-xs">
                                        Rent (KES)
                                    </Label>
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        inputMode="decimal"
                                        value={unit.rent_amount}
                                        onChange={(event) =>
                                            update(
                                                index,
                                                'rent_amount',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="0"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    className="self-end text-muted-foreground"
                                    aria-label={`Remove unit ${unit.name || index + 1}`}
                                    onClick={() => removeRow(index)}
                                    disabled={form.data.units.length === 1}
                                >
                                    <Trash2 className="size-4" />
                                </Button>
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={addRow}
                        >
                            <Plus className="size-4" />
                            Add row
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={() => setPasteOpen((value) => !value)}
                        >
                            Paste a list
                        </Button>
                    </div>

                    {pasteOpen && (
                        <div className="space-y-2 rounded-lg border border-border p-3">
                            <Label className="text-xs">
                                One unit name per line
                            </Label>
                            <textarea
                                className="min-h-24 w-full rounded-md border border-input bg-transparent p-2 text-sm"
                                value={pasteText}
                                onChange={(event) =>
                                    setPasteText(event.target.value)
                                }
                                placeholder={'A1\nA2\nA3'}
                            />
                            <Button
                                type="button"
                                size="sm"
                                onClick={applyPaste}
                            >
                                Use this list
                            </Button>
                        </div>
                    )}
                </form>
            )}
        </ResponsiveOverlay>
    );
}
