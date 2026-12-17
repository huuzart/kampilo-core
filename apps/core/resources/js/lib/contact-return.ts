// An opaque, tab-specific identifier in the fragment stays out of server logs.
// The destination must resolve the ID again with its own current permissions.
export function contactReturn(hash: string) {
    return /^#new-person=([a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12})$/i.exec(hash)?.[1];
}

export function sendCreatedPerson(token: string, organisation: string, person: { id: string; kind: string }) {
    if (person.kind !== 'person' || !person.id || !contactReturn('#new-person=' + token)) return;
    if (typeof BroadcastChannel === 'undefined') return;

    const channel = new BroadcastChannel('kampilo.contact.' + token);
    const timer = window.setTimeout(() => channel.close(), 15000);
    channel.onmessage = ({ data }) => {
        if (data?.accepted !== person.id || data.organisation !== organisation) return;
        window.clearTimeout(timer);
        channel.close();
        window.close();
    };
    channel.postMessage({ organisation, id: person.id });
}
