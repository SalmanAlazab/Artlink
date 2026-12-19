@extends('layouts.app')

@section('title', $profile['designer']['display_name'] . ' — ' . __('artlink.site_name'))

@section('content')
@php
    $loc = $locale ?? app()->getLocale();
    $designer = $profile['designer'];
    $meta = $profile['meta'];
@endphp

<section class="designer-hero">
    <div class="container">
        <a class="back-link back-link-light" href="{{ route('catalog.index', ['lang' => $loc]) }}">
            {!! $loc === 'ar' ? '&rarr;' : '&larr;' !!} {{ __('artlink.back_to_gallery') }}
        </a>

        <div class="designer-profile-card">
            <img class="designer-avatar-lg" src="{{ $designer['avatar_path'] }}" alt="{{ $designer['display_name'] }}" width="96" height="96">
            <div class="designer-profile-info">
                <h1 class="designer-profile-name">
                    {{ $designer['display_name'] }}
                    @if($designer['is_verified'])
                        <span class="verified-pill">{{ __('artlink.verified_designer') }}</span>
                    @endif
                </h1>

                @if(!empty($designer['specialty']))
                    <p class="designer-profile-specialty">{{ $designer['specialty'] }}</p>
                @endif

                @if(!empty($designer['bio']))
                    <p class="designer-profile-bio">{!! nl2br(e($designer['bio'])) !!}</p>
                @endif

                <div class="designer-profile-actions">
                    @foreach($profile['contact_links'] as $link)
                        <a
                            class="btn {{ $link['channel'] === 'whatsapp' ? 'btn-whatsapp' : 'btn-email' }}"
                            href="{{ $link['url'] }}"
                            data-track-contact="1"
                            data-designer-id="{{ $designer['id'] }}"
                            data-channel-type="{{ $link['channel'] }}"
                            @if($link['external']) target="_blank" rel="noopener noreferrer" @endif
                        >
                            {{ $link['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <h2 class="section-heading">{{ __('artlink.designer_works_title') }} ({{ $meta['total_items'] }})</h2>

        @if(count($profile['artworks']) === 0)
            <div class="empty-state">
                <p>{{ __('artlink.empty_title') }}</p>
            </div>
        @else
            <div class="artwork-grid">
                @foreach($profile['artworks'] as $artwork)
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
                                loading="lazy"
                                decoding="async"
                            >
                        </a>
                        <div class="artwork-card-body">
                            <div class="artwork-meta-row">
                                @if(!empty($artwork['category']))
                                    <span class="category-tag">{{ $artwork['category']['name'] }}</span>
                                @endif
                                <time class="publish-date" datetime="{{ $artwork['created_at'] }}">{{ substr($artwork['created_at'], 0, 10) }}</time>
                            </div>
                            <h3 class="artwork-title">
                                <a href="{{ route('catalog.show', ['slug' => $artwork['slug'], 'lang' => $loc]) }}">{{ $artwork['title'] }}</a>
                            </h3>
                            @if(!empty($artwork['summary']))
                                <p class="artwork-summary">{{ $artwork['summary'] }}</p>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            @if($meta['total_pages'] > 1)
                <nav class="pagination-bar" aria-label="Pagination">
                    @if($meta['has_previous'])
                        <a class="btn btn-outline" href="{{ request()->fullUrlWithQuery(['page' => $meta['page'] - 1, 'lang' => $loc]) }}">{{ __('artlink.pagination_prev') }}</a>
                    @else
                        <span class="btn btn-outline is-disabled" aria-disabled="true">{{ __('artlink.pagination_prev') }}</span>
                    @endif
                    <span class="pagination-info">{{ __('artlink.pagination_status', ['page' => $meta['page'], 'total' => $meta['total_pages']]) }}</span>
                    @if($meta['has_next'])
                        <a class="btn btn-outline" href="{{ request()->fullUrlWithQuery(['page' => $meta['page'] + 1, 'lang' => $loc]) }}">{{ __('artlink.pagination_next') }}</a>
                    @else
                        <span class="btn btn-outline is-disabled" aria-disabled="true">{{ __('artlink.pagination_next') }}</span>
                    @endif
                </nav>
            @endif
        @endif
    </div>
</section>
@endsection
