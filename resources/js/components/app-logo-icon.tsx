import type { SVGAttributes } from "react";

export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="106 106 300 300"
            xmlns="http://www.w3.org/2000/svg"
        >
            <path
                fillRule="evenodd"
                clipRule="evenodd"
                d="M256 106a150 150 0 1 0 0 300a150 150 0 1 0 0-300zM226 182h40v114h56v40h-80a16 16 0 0 1-16-16z"
            />
        </svg>
    );
}
