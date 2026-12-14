export default function PasswordRequirements({
    requirements = [],
    id = 'password-requirements',
}: {
    requirements?: string[];
    id?: string;
}) {
    return requirements.length > 0 ? (
        <div id={id}>
            <p className="sr-only">Wachtwoordeisen</p>
            <ul className="list-inside list-disc space-y-1 text-sm leading-relaxed text-muted-foreground">
                {requirements.map((requirement) => (
                    <li key={requirement}>{requirement}</li>
                ))}
            </ul>
        </div>
    ) : null;
}
