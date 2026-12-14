import { useRef } from 'react';

export function useContactRequestKey() {
    const submitted = useRef<{ signature: string; key: string } | null>(null);
    return (payload: unknown, currentKey: ReturnType<Crypto['randomUUID']>) => {
        const signature = JSON.stringify(payload);
        const key =
            submitted.current?.key === currentKey &&
            submitted.current.signature !== signature
                ? crypto.randomUUID()
                : currentKey;
        submitted.current = { signature, key };
        return key;
    };
}
