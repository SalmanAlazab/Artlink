@extends('layouts.app')

@section('title', $artwork['title'] . ' — ' . __('artlink.site_name'))

@section('content')
@php
    $loc = $locale ?? app()->getLocale();
    $designer = $artwork['designer'] ?? null;
@endphp

<section class="detail-section">
    <div class="container">
        <a class="back-link" href="{{ route('catalog.index', ['lang' => $loc]) }}">
            {!! $loc === 'ar' ? '&rarr;' : '&larr;' !!} {{ __('artlink.back_to_gallery') }}
        </a>

        <div class="detail-grid">
            <div class="detail-media-card">
                <img
                    class="detail-cover"
                    src="{{ $artwork['cover_image'] }}"
                    alt="{{ $artwork['title'] }}"
                    width="1200"
                    height="750"
                    fetchpriority="high"
                    decoding="async"
                >
            </div>

            <aside class="detail-info-panel">
                <div class="detail-badges">
                    @if(!empty($artwork['category']))
                        <a class="category-tag" href="{{ route('catalog.index', ['category_id' => $artwork['category']['id'], 'lang' => $loc]) }}">
                            {{ $artwork['category']['name'] }}
                        </a>
                    @endif
                    @if($artwork['is_featured'])
                        <span class="badge-featured-inline">{{ __('artlink.featured_badge') }}</span>
                    @endif
                </div>

                <h1 class="detail-title">{{ $artwork['title'] }}</h1>

                <p class="detail-date">
                    {{ __('artlink.published_on') }}:
                    <time datetime="{{ $artwork['created_at'] }}">{{ substr($artwork['created_at'], 0, 10) }}</time>
                </p>

                @if(!empty($artwork['description']))
                    <div class="detail-description">
                        <h2>{{ __('artlink.about_artwork') }}</h2>
                        <p>{!! nl2br(e($artwork['description'])) !!}</p>
                    </div>
                @endif

                @if($designer)
                    <div class="designer-contact-box">
                        <div class="designer-box-header">
                            <img class="designer-avatar" src="{{ $designer['avatar_path'] }}" alt="{{ $designer['display_name'] }}" width="56" height="56">
                            <div>
                                <a class="designer-box-name" href="{{ route('designers.show', ['slug' => $designer['slug'], 'lang' => $loc]) }}">
                                    {{ $designer['display_name'] }}
                                    @if($designer['is_verified'])
                                        <span class="verified-dot" title="{{ __('artlink.verified_designer') }}">&#10003;</span>
                                    @endif
                                </a>
                                @if(!empty($designer['specialty']))
                                    <p class="designer-box-specialty">{{ $designer['specialty'] }}</p>
                                @endif
                                @if(!empty($designer['city']))
                                    <p class="designer-box-city">{{ $designer['city'] }}</p>
                                @endif
                            </div>
                        </div>

                        <h3 class="contact-box-title">{{ __('artlink.contact_designer') }}</h3>
                        <p class="contact-box-hint">{{ __('artlink.contact_hint') }}</p>

                        <div class="contact-cta-stack">
                            @foreach($artwork['contact_links'] as $link)
                                <a
                                    class="btn btn-block {{ $link['channel'] === 'whatsapp' ? 'btn-whatsapp' : 'btn-email' }}"
                                    href="{{ $link['url'] }}"
                                    data-track-contact="1"
                                    data-designer-id="{{ $designer['id'] }}"
                                    data-artwork-id="{{ $artwork['id'] }}"
                                    data-channel-type="{{ $link['channel'] }}"
                                    @if($link['external']) target="_blank" rel="noopener noreferrer" @endif
                                >
                                    {{ $link['label'] }}
                                </a>
                            @endforeach
                            <a class="btn btn-block btn-outline" href="{{ route('designers.show', ['slug' => $designer['slug'], 'lang' => $loc]) }}">
                                {{ __('artlink.view_portfolio') }}
                            </a>
                        </div>
                    </div>
                @endif
            </aside>
        </div>
    </div>
</section>
@endsection
