import { router } from '@inertiajs/react';
import { Search, User, Library, GraduationCap } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

const ICONS = {
    user: User,
    teacher: Library,
    student: GraduationCap,
};

export default function GlobalSearch() {
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [results, setResults] = useState([]);
    const [activeIndex, setActiveIndex] = useState(0);
    const containerRef = useRef(null);
    const inputRef = useRef(null);
    const debounceRef = useRef(null);

    const search = useCallback(async (term) => {
        if (!term.trim()) {
            setResults([]);
            return;
        }

        try {
            const response = await fetch(route('search', {}, false)+'?q='+encodeURIComponent(term), {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const data = await response.json();
            setResults(data);
        } catch (error) {
            console.error('Global search failed:', error);
            setResults([]);
        }
    }, []);

    useEffect(() => {
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }

        debounceRef.current = setTimeout(() => {
            search(query);
        }, 300);

        return () => {
            if (debounceRef.current) {
                clearTimeout(debounceRef.current);
            }
        };
    }, [query, search]);

    const goTo = useCallback((url) => {
        setQuery('');
        setOpen(false);
        setActiveIndex(0);
        router.visit(url);
    }, []);

    const handleKeyDown = (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((i) => Math.min(i + 1, results.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((i) => Math.max(i - 1, 0));
        } else if (event.key === 'Enter' && results[activeIndex]) {
            event.preventDefault();
            goTo(results[activeIndex].url);
        } else if (event.key === 'Escape') {
            setOpen(false);
        }
    };

    return (
        <div ref={containerRef} className="relative hidden w-full max-w-md md:block">
            <div className="relative">
                <Search
                    size={16}
                    className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                />
                <input
                    ref={inputRef}
                    type="text"
                    value={query}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setOpen(true);
                        setActiveIndex(0);
                    }}
                    onFocus={() => setOpen(true)}
                    onKeyDown={handleKeyDown}
                    placeholder="Search users, teachers, students… (Ctrl+K)"
                    className="w-full rounded-lg border-gray-300 bg-gray-50 py-2 pl-9 pr-3 text-sm text-gray-700 focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200"
                />
            </div>

            {open && results.length > 0 && (
                <ul className="absolute z-50 mt-2 w-full overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                    {results.map((item, index) => {
                        const Icon = ICONS[item.type] ?? User;
                        return (
                            <li key={item.url}>
                                <button
                                    type="button"
                                    onMouseEnter={() => setActiveIndex(index)}
                                    onClick={() => goTo(item.url)}
                                    className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm ${
                                        index === activeIndex
                                            ? 'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300'
                                            : 'text-gray-700 dark:text-gray-200'
                                    }`}
                                >
                                    <Icon size={16} />
                                    <div className="min-w-0 flex-1">
                                        <div className="text-sm font-medium truncate">{item.title}</div>
                                        <div className="text-xs text-gray-500 dark:text-gray-400 truncate">
                                            {item.subtitle}
                                        </div>
                                    </div>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
        </div>
    );
}
