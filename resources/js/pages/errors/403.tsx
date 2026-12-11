import ErrorPage from '@/components/error-page';

export default function NotAllowed() {
    return (
        <ErrorPage
            status={403}
            title="Not allowed"
            message="You do not have permission to view this page."
        />
    );
}
