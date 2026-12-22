import React, { useEffect } from 'react';
import ContentContainer from '@/components/elements/ContentContainer';
import { CSSTransition } from 'react-transition-group';
import tw from 'twin.macro';
import FlashMessageRender from '@/components/FlashMessageRender';
import { Attribution, useBrand } from '@/components/nodeaevor/Brand';
import useMotionPreference from '@/components/nodeaevor/useMotionPreference';

export interface PageContentBlockProps {
    title?: string;
    className?: string;
    showFlashKey?: string;
}

const PageContentBlock: React.FC<PageContentBlockProps> = ({ title, showFlashKey, className, children }) => {
    const brand = useBrand();
    const reduced = useMotionPreference();
    useEffect(() => {
        if (title) {
            document.title = `${title} · ${brand.title}`;
        }
    }, [title, brand.title]);

    return (
        <CSSTransition timeout={reduced ? 0 : 150} classNames={'fade'} appear in>
            <div className="na-route-page">
                <ContentContainer css={tw`my-4 sm:my-10`} className={className}>
                    {showFlashKey && <FlashMessageRender byKey={showFlashKey} css={tw`mb-4`} />}
                    {children}
                </ContentContainer>
                <Attribution />
            </div>
        </CSSTransition>
    );
};

export default PageContentBlock;
