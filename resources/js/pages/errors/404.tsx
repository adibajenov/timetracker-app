import ErrorPage from '@/components/error-page';

export default function PageNotFound() {
    return (
        <ErrorPage
            status={404}
            title="Page not found"
            message="We could not find that page."
        />
    );
}
