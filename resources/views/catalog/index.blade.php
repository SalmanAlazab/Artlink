@extends('layouts.app')

@section('title')
    @if(!empty($catalog['active_category']))
        {{ $catalog['active_category']['name'] }} — {{ __('artlink.site_name') }}
    @else
        {{ __('artlink.site_name') }} — {{ __('artlink.tagline') }}
    @endif
@endsection

@section('content')
@php
    $loc = $catalog['locale'];
    $meta = $catalog['meta'];
    $activeCat = $catalog['active_category'];
    $sort = $catalog['sort'];
    $search = $catalog['search'];
@endphp

<section class="hero-band" data-artlink-catalog-root="1" data-locale="{{ $loc }}" data-sort="{{ $sort }}" data-category-id="{{ $activeCat['id'] ?? '' }}" data-designer-id="{{ $catalog['designer_id'] ?? '' }}" data-page="{{ $meta['page'] }}">
    <div class="container hero-content">
        <span class="hero-badge" data-i18n-key="hero_badge">{{ __('artlink.hero_badge') }}</span>
        <h1 class="hero-title" data-i18n-key="hero_title">{{ __('artlink.hero_title') }}</h1>
        <p class="hero-subtitle" data-i18n-key="hero_subtitle">{{ __('artlink.hero_subtitle') }}</p>

        <form class="search-bar" data-artlink-search-form="1" action="{{ route('catalog.index') }}" method="get" role="search">
            <input type="hidden" name="lang" value="{{ $loc }}">
            @if($activeCat)
                <input type="hidden" name="category_id" value="{{ $activeCat['id'] }}">
            @endif
            <input type="hidden" name="sort" value="{{ $sort }}">
            <input
                type="search"
                name="q"
                class="search-input"
                value="{{ $search ?? '' }}"
                placeholder="{{ __('artlink.search_placeholder') }}"
                maxlength="80"
                aria-label="{{ __('artlink.search_placeholder') }}"
            >
            <button type="submit" class="btn btn-coral" data-i18n-key="search_button">{{ __('artlink.search_button') }}</button>
            @if($activeCat || $search)
                <a class="btn btn-ghost-light" data-artlink-clear="1" data-i18n-key="clear_filters" href="{{ route('catalog.index', ['lang' => $loc]) }}">
                    {{ __('artlink.clear_filters') }}
                </a>
            @endif
        </form>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <div class="category-bar" data-artlink-categories="1" role="navigation" aria-label="{{ __('artlink.category_label') }}">
            <a
                class="category-pill {{ $activeCat === null ? 'is-active' : '' }}"
                data-artlink-category=""
                href="{{ request()->fullUrlWithQuery(['category_id' => null, 'category' => null, 'page' => null, 'lang' => $loc]) }}"
            >
                {{ __('artlink.all_categories') }}
            </a>
            @foreach($catalog['categories'] as $category)
                <a
                    class="category-pill {{ ($activeCat && $activeCat['id'] === $category['id']) ? 'is-active' : '' }}"
                    data-artlink-category="{{ $category['id'] }}"
                    href="{{ request()->fullUrlWithQuery(['category_id' => $category['id'], 'category' => null, 'page' => null, 'lang' => $loc]) }}"
                >
                    {{ $category['name'] }}
                </a>
            @endforeach
        </div>

        <div class="catalog-toolbar">
            <p class="results-summary" data-artlink-results-summary="1">
                {{ __('artlink.results_count', ['shown' => count($catalog['data']), 'total' => $meta['total_items']]) }}
            </p>
            <div class="sort-controls">
                <a class="category-pill {{ $sort === 'latest' ? 'is-active' : '' }}" data-artlink-sort="latest" data-i18n-key="sort_latest" href="{{ request()->fullUrlWithQuery(['sort' => 'latest', 'page' => null, 'lang' => $loc]) }}">
                    {{ __('artlink.sort_latest') }}
                </a>
                <a class="category-pill {{ $sort === 'featured' ? 'is-active' : '' }}" data-artlink-sort="featured" data-i18n-key="sort_featured" href="{{ request()->fullUrlWithQuery(['sort' => 'featured', 'page' => null, 'lang' => $loc]) }}">
                    {{ __('artlink.sort_featured') }}
                </a>
            </div>
        </div>

        <div data-artlink-feed-region="1" aria-live="polite">

        @if(count($catalog['data']) === 0)
            <div class="empty-state">
                <h2>{{ __('artlink.empty_title') }}</h2>
                <p>{{ __('artlink.empty_subtitle') }}</p>
                <a class="btn btn-navy" href="{{ route('catalog.index', ['lang' => $loc]) }}">{{ __('artlink.clear_filters') }}</a>
            </div>
        @else
            <div class="artwork-grid">
                @foreach($catalog['data'] as $artwork)
                    <article class="artwork-card">
                        <a class="artwork-thumb-link" href="{{ route('catalog.show', ['slug' => $artwork['slug'], 'lang' => $loc]) }}">
                            <img
                                class="artwork-thumb"
                                src="{{ $artwork['thumbnail_image'] }}"
                                @if(!empty($artwork['thumbnail_srcset']))
                                    srcset="{{ $artwork['thumbnail_srcset'] }}"
                                    sizes="{{ $artwork['thumbnail_sizes'] }}"
                                @endif
                                alt="{{ $artwork['title'] }}"
                                width="640"
                                height="400"
                                @if($loop->index < 2)
                                    loading="eager"
                                    fetchpriority="high"
                                @else
                                    loading="lazy"
                                @endif
                                decoding="async"
                            >
                            @if($artwork['is_featured'])
                                <span class="badge-featured">{{ __('artlink.featured_badge') }}</span>
                            @endif
                        </a>

                        <div class="artwork-card-body">
                            <div class="artwork-meta-row">
                                @if(!empty($artwork['category']))
                                    <a class="category-tag" href="{{ route('catalog.index', ['category_id' => $artwork['category']['id'], 'lang' => $loc]) }}">
                                        {{ $artwork['category']['name'] }}
                                    </a>
                                @endif
                                <time class="publish-date" datetime="{{ $artwork['created_at'] }}">
                                    {{ substr($artwork['created_at'], 0, 10) }}
                                </time>
                            </div>

                            <h2 class="artwork-title">
                                <a href="{{ route('catalog.show', ['slug' => $artwork['slug'], 'lang' => $loc]) }}">
                                    {{ $artwork['title'] }}
                                </a>
                            </h2>

                            @if(!empty($artwork['summary']))
                                <p class="artwork-summary">{{ $artwork['summary'] }}</p>
                            @endif

                            @if(!empty($artwork['designer']))
                                <div class="designer-mini">
                                    <a class="designer-mini-link" href="{{ route('designers.show', ['slug' => $artwork['designer']['slug'], 'lang' => $loc]) }}">
                                        <span class="designer-name">{{ $artwork['designer']['display_name'] }}</span>
                                        @if($artwork['designer']['is_verified'])
                                            <span class="verified-dot" title="{{ __('artlink.verified_designer') }}">&#10003;</span>
                                        @endif
                                    </a>
                                </div>
                            @endif

                            @if(!empty($artwork['contact_links']))
                                <div class="card-contact-actions">
                                    @foreach($artwork['contact_links'] as $link)
                                        <a
                                            class="btn btn-sm {{ $link['channel'] === 'whatsapp' ? 'btn-whatsapp' : 'btn-email' }}"
                                            href="{{ $link['url'] }}"
                                            data-track-contact="1"
                                            data-designer-id="{{ $artwork['designer_id'] }}"
                                            data-artwork-id="{{ $artwork['id'] }}"
                                            data-channel-type="{{ $link['channel'] }}"
                                            @if($link['external']) target="_blank" rel="noopener noreferrer" @endif
                                        >
                                            {{ $link['label'] }}
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if($meta['total_pages'] > 1)
                <nav class="pagination-bar" aria-label="Pagination">
                    @if($meta['has_previous'])
                        <a class="btn btn-outline" href="{{ request()->fullUrlWithQuery(['page' => $meta['page'] - 1, 'lang' => $loc]) }}">
                            {{ __('artlink.pagination_prev') }}
                        </a>
                    @else
                        <span class="btn btn-outline is-disabled" aria-disabled="true">{{ __('artlink.pagination_prev') }}</span>
                    @endif

                    <span class="pagination-info">
                        {{ __('artlink.pagination_status', ['page' => $meta['page'], 'total' => $meta['total_pages']]) }}
                    </span>

                    @if($meta['has_next'])
                        <a class="btn btn-outline" href="{{ request()->fullUrlWithQuery(['page' => $meta['page'] + 1, 'lang' => $loc]) }}">
                            {{ __('artlink.pagination_next') }}
                        </a>
                    @else
                        <span class="btn btn-outline is-disabled" aria-disabled="true">{{ __('artlink.pagination_next') }}</span>
                    @endif
                </nav>
            @endif
        @endif
        </div>
    </div>
</section>
@endsection
