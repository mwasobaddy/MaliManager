import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { OverlayFooter } from '@/components/overlay-footer';
import { ResponsiveOverlay } from '@/components/responsive-overlay';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store as storePropertyRoute } from '@/routes/tenant/properties';

type Props = {
    open: boolean;
    onClose: () => void;
};

export function SimpleAddHouseSheet({ open, onClose }: Props) {
    const form = useForm({
        name: '',
        city: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        form.post(storePropertyRoute().url, {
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
            title="Add a house"
            description="The name and area are enough. Units and tenants can follow."
            footer={
                <OverlayFooter
                    onCancel={onClose}
                    actions={[
                        {
                            label: form.processing ? 'Adding…' : 'Add house',
                            tone: 'primary',
                            type: 'submit',
                            form: 'simple-add-house-form',
                            disabled: form.processing,
                        },
                    ]}
                />
            }
        >
            <form
                id="simple-add-house-form"
                onSubmit={submit}
                className="space-y-4 pb-4"
            >
                <div className="grid gap-2">
                    <Label htmlFor="simple-house-name">House name</Label>
                    <Input
                        id="simple-house-name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        placeholder="Kahawa Apartments"
                        autoFocus
                    />
                    <InputError message={form.errors.name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="simple-house-area">Area or estate</Label>
                    <Input
                        id="simple-house-area"
                        value={form.data.city}
                        onChange={(event) =>
                            form.setData('city', event.target.value)
                        }
                        placeholder="Kahawa Wendani"
                    />
                    <InputError message={form.errors.city} />
                    <p className="text-xs text-muted-foreground">
                        Use the name and area your tenants know.
                    </p>
                </div>
            </form>
        </ResponsiveOverlay>
    );
}
