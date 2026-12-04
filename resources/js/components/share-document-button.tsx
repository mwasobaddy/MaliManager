import { router } from '@inertiajs/react';
import { Copy, Download, MessageCircle, Share2, ShieldOff } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useT } from '@/lib/i18n';

type Props = {
    url: string;
    label: string;
    size?: 'sm' | 'icon';
    pdfUrl?: string;
    revokeUrl?: string;
};

/**
 * Copy or WhatsApp one signed document link. The link is the grant, so a
 * tenant without an account can open the receipt or agreement.
 */
export function ShareDocumentButton({
    url,
    label,
    size = 'icon',
    pdfUrl,
    revokeUrl,
}: Props) {
    const t = useT();

    async function copy() {
        try {
            await navigator.clipboard.writeText(url);
            toast.success(t('share.copied'));
        } catch {
            toast.error(t('share.copy_failed'));
        }
    }

    function whatsapp() {
        window.open(
            `https://wa.me/?text=${encodeURIComponent(`${label}: ${url}`)}`,
            '_blank',
            'noopener,noreferrer',
        );
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size={size}
                    aria-label={t('share.title')}
                >
                    <Share2 className="size-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem onClick={() => void copy()}>
                    <Copy className="size-4" />
                    {t('share.copy_link')}
                </DropdownMenuItem>
                <DropdownMenuItem onClick={whatsapp}>
                    <MessageCircle className="size-4" />
                    {t('share.whatsapp')}
                </DropdownMenuItem>
                {pdfUrl && (
                    <DropdownMenuItem asChild>
                        <a href={pdfUrl} target="_blank" rel="noreferrer">
                            <Download className="size-4" />
                            {t('share.download_pdf')}
                        </a>
                    </DropdownMenuItem>
                )}
                {revokeUrl && (
                    <DropdownMenuItem
                        onClick={() => {
                            router.delete(revokeUrl, { preserveScroll: true });
                            toast.success(t('share.revoked'));
                        }}
                    >
                        <ShieldOff className="size-4" />
                        {t('share.revoke')}
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
