import React from 'react';
import { useStoreState } from '@/state/hooks';

const palette = ['#2f63ac', '#6846ad', '#087763', '#a34361', '#41547c'];

interface Props {
    name?: string;
    size?: number;
}

const _Avatar = ({ name = 'System', size = 36 }: Props) => {
    const colorIndex = Array.from(name).reduce((sum, character) => (sum + character.charCodeAt(0)) % palette.length, 0);

    return (
        <span
            aria-hidden='true'
            className='na-avatar'
            style={{ width: size, height: size, backgroundColor: palette[colorIndex] }}
        >
            {name.trim().charAt(0).toUpperCase() || 'S'}
        </span>
    );
};

const _UserAvatar = (props: Omit<Props, 'name'>) => {
    const username = useStoreState((state) => state.user.data?.username);
    return <_Avatar {...props} name={username} />;
};

_Avatar.displayName = 'Avatar';
_UserAvatar.displayName = 'Avatar.User';

const Avatar = Object.assign(_Avatar, {
    User: _UserAvatar,
});

export default Avatar;
