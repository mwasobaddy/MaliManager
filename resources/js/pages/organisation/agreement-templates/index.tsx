import { Head, Link } from '@inertiajs/react';
import { FileText, SquarePen, Plus, Trash2 } from 'lucide-react';
import Heading from '@/components/heading';
import { LabelledIconButton } from '@/components/labelled-icon-button';
import { Button } from '@/components/ui/button';
import { Empty } from '@/components/ui/empty';
import agreementTemplates from '@/routes/tenant/agreement-templates';

type Template = {
    id: number;
    name: string;
    language: string;
    body_html: string;
    created_at: string;
};

type Props = {
    scope: 'organization' | 'property';
    propertySlug?: string;
    templates: Template[];
};

export default function AgreementTemplatesIndex({
    scope,
    propertySlug,
    templates,
}: Props) {
    const back =
        scope === 'organization'
            ? agreementTemplates.orgIndex()
            : agreementTemplates.propertyIndex({
                  property: propertySlug ?? '',
              });
    const createHref =
        scope === 'organization'
            ? agreementTemplates.create().url
            : agreementTemplates.propertyCreate({
                  property: propertySlug ?? '',
              }).url;

    return (
        <>
            <Head title="Agreement templates" />
            <div className="mb-2">
                <Link
                    href={back.url}
                    className="text-sm text-muted-foreground underline"
                >
                    ← Back
                </Link>
            </div>
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Heading
                        className="min-w-0 flex-1"
                        level="h1"
                        title="Agreement templates"
                        description="Reusable lease agreements with {{placeholders}} that auto-fill from lease data."
                    />
                    <LabelledIconButton
                        icon={<Plus />}
                        label="New template"
                        tooltip="Create a reusable lease agreement"
                        color="primary"
                        href={createHref}
                        className="ml-auto max-w-20 sm:max-w-24"
                    />
                </div>

                {templates.length === 0 ? (
                    <Empty
                        icon={<FileText className="size-4" />}
                        title="No templates yet"
                        description="Create one to reuse it across occupants."
                    />
                ) : (
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <th className="px-3 py-2">Name</th>
                                <th className="px-3 py-2">Language</th>
                                <th className="hidden px-3 py-2 md:table-cell">
                                    Preview
                                </th>
                                <th className="px-3 py-2 text-right">
                                    Actions
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {templates.map((template) => (
                                <tr
                                    key={template.id}
                                    className="border-b last:border-0"
                                >
                                    <td className="px-3 py-2 font-medium">
                                        {template.name}
                                    </td>
                                    <td className="px-3 py-2 text-xs whitespace-nowrap text-muted-foreground uppercase">
                                        {template.language === 'sw'
                                            ? 'Kiswahili'
                                            : 'English'}
                                    </td>
                                    <td className="hidden max-w-md truncate px-3 py-2 text-muted-foreground md:table-cell">
                                        {template.body_html
                                            .replace(/<[^>]+>/g, ' ')
                                            .slice(0, 120)}
                                    </td>
                                    <td className="px-3 py-2">
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="sm"
                                            >
                                                <Link
                                                    href={
                                                        scope === 'organization'
                                                            ? agreementTemplates.edit(
                                                                  {
                                                                      template:
                                                                          template.id,
                                                                  },
                                                              )
                                                            : agreementTemplates.propertyEdit(
                                                                  {
                                                                      property:
                                                                          propertySlug ??
                                                                          '',
                                                                      template:
                                                                          template.id,
                                                                  },
                                                              )
                                                    }
                                                >
                                                    <SquarePen className="size-4" />
                                                </Link>
                                            </Button>
                                            <Button
                                                asChild
                                                variant="ghost"
                                                size="sm"
                                                className="text-status-danger"
                                            >
                                                <Link
                                                    href={
                                                        scope === 'organization'
                                                            ? agreementTemplates.destroy(
                                                                  {
                                                                      template:
                                                                          template.id,
                                                                  },
                                                              )
                                                            : agreementTemplates.propertyDestroy(
                                                                  {
                                                                      property:
                                                                          propertySlug ??
                                                                          '',
                                                                      template:
                                                                          template.id,
                                                                  },
                                                              )
                                                    }
                                                    method="delete"
                                                >
                                                    <Trash2 className="size-4" />
                                                </Link>
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
        </>
    );
}

AgreementTemplatesIndex.layout = {
    breadcrumbs: [{ title: 'Agreement templates' }],
};
