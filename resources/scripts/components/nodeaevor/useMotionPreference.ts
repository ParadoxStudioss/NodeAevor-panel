import { useEffect, useState } from 'react';

export const readReducedMotion = () =>
    typeof document !== 'undefined' &&
    (document.documentElement.dataset.naMotion === 'off' ||
        (typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches));

export default function useMotionPreference(): boolean {
    const [reduced, setReduced] = useState(readReducedMotion);
    useEffect(() => {
        const update = () => setReduced(readReducedMotion());
        window.addEventListener('nodeaevor:appearance', update);
        update();
        return () => window.removeEventListener('nodeaevor:appearance', update);
    }, []);
    return reduced;
}
