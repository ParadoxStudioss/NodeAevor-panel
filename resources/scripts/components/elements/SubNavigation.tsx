import styled from 'styled-components/macro';
import tw from 'twin.macro';

const SubNavigation = styled.nav`
    ${tw`w-full overflow-x-auto`};
    background: var(--surface);
    border-bottom: 1px solid var(--border);

    & > div {
        ${tw`flex items-center text-sm mx-auto px-3 py-2`};
        max-width: 1200px;
        gap: 5px;

        & > a,
        & > div {
            ${tw`inline-block py-3 px-4 no-underline whitespace-nowrap`};
            color: var(--muted);
            border-radius: 10px;
            border: 1px solid transparent;
            transition: background-color var(--na-surface-action), border-color var(--na-surface-action),
                color var(--na-surface-action);

            &:hover {
                color: var(--text);
                background: var(--elevated);
            }

            &:active,
            &[aria-current='page'] {
                color: var(--text);
                border-color: color-mix(in srgb, var(--accent) 45%, transparent);
                background: color-mix(in srgb, var(--accent) 15%, var(--surface));
            }
        }
    }
`;

export default SubNavigation;
