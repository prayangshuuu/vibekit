import { Button } from '@/components/ui/button';
import { toast } from '@/lib/toast';
import { Check, Copy } from 'lucide-react';
import { useEffect, useState } from 'react';

export function CopyButton({ value, label = 'Copy' }: { value: string; label?: string }) {
    const [copied, setCopied] = useState(false);

    useEffect(() => {
        if (!copied) {
            return;
        }
        const timer = setTimeout(() => setCopied(false), 2000);
        return () => clearTimeout(timer);
    }, [copied]);

    async function copy() {
        try {
            // The clipboard API is missing on plain HTTP origins other than localhost.
            await navigator.clipboard.writeText(value);
            setCopied(true);
        } catch {
            toast('Could not copy. Select the text and copy it manually.', 'error');
        }
    }

    return (
        <Button type="button" size="sm" variant="outline" className="text-foreground" onClick={() => void copy()}>
            {copied ? <Check aria-hidden /> : <Copy aria-hidden />}
            <span aria-live="polite">{copied ? 'Copied' : label}</span>
        </Button>
    );
}
