/** Confirms what a form just did, such as an email that was sent. */
export function FormStatus({ message }: { message?: string | null }) {
    return message ? (
        <p role="status" className="text-success mb-4 text-center text-sm font-medium">
            {message}
        </p>
    ) : null;
}
