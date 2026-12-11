import type { SVGAttributes } from 'react';

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 40 40" xmlns="http://www.w3.org/2000/svg">
            <path
                fillRule="evenodd"
                clipRule="evenodd"
                d="M20 2a18 18 0 1 0 0 36 18 18 0 0 0 0-36Zm0 4a14 14 0 1 1 0 28 14 14 0 0 1 0-28Z"
            />
            <path d="M18.5 11h3v8.5l5.8 3.5-1.5 2.6-7.3-4.4V11Z" />
        </svg>
    );
}
