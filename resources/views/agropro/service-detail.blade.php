<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $service->title }} | ABJ Builders</title>
    <link rel="stylesheet" href="{{ asset('templates/agropro/css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('templates/agropro/css/style.css') }}">
    <link rel="stylesheet" href="{{ asset('templates/agropro/css/responsive.css') }}">
</head>
<body class="main-layout service-detail-page">
    <header class="header-area service-detail-header">
        <div class="container d-flex align-items-center justify-content-between">
            <a href="{{ route('home') }}" aria-label="ABJ Builders home">
                <img class="service-detail-logo" src="{{ asset('images/abj-builders-logo.png') }}" alt="ABJ Builders">
            </a>
            <a class="service-back-link" href="{{ route('home') }}#services">Back to services</a>
        </div>
    </header>

    <main class="service-detail-main">
        <div class="container">
            <p class="service-breadcrumb"><a href="{{ route('home') }}">Home</a> / Services / {{ $service->title }}</p>
            <section class="service-detail-hero row align-items-stretch">
                <div class="col-lg-7">
                    <img class="service-detail-image" src="{{ $service->image_url }}" alt="{{ $service->title }}">
                </div>
                <div class="col-lg-5 service-detail-overview">
                    <span class="service-detail-eyebrow">ABJ Builders · Service details</span>
                    <h1>{{ $service->title }}</h1>
                    <p class="service-detail-description">{{ $service->description }}</p>
                    <div class="service-price-card">
                        <span>Price details</span>
                        <p>{{ $service->price_details ?: 'Contact us for current pricing.' }}</p>
                    </div>
                    @if($service->brochure_url)
                        <div class="service-brochure-card">
                            <img class="service-brochure-preview" src="{{ $service->brochure_url }}" alt="{{ $service->title }} brochure preview">
                            <a class="service-brochure-link" href="{{ $service->brochure_url }}" download aria-label="Download {{ $service->title }} brochure">
                                <svg class="service-brochure-download-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                                    <path d="M12 3v12m0 0 4-4m-4 4-4-4M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                                <span>Download brochure</span>
                            </a>
                        </div>
                    @else
                        <p class="service-brochure-missing">Brochure is not available yet. Contact us for more details.</p>
                    @endif
                </div>
            </section>

            <section class="row service-detail-content">
                <div class="col-lg-7">
                    <article class="service-info-card">
                        <h2>Land details</h2>
                        @if($service->land_details)
                            <p>{!! nl2br(e($service->land_details)) !!}</p>
                        @else
                            <p>Land details will be shared by our team. Please request a site visit for more information.</p>
                        @endif
                        @if($service->land_layout_url)
                            <a class="service-brochure-link service-layout-link" href="{{ $service->land_layout_url }}" download aria-label="Download land layout for {{ $service->title }}">
                                <svg class="service-brochure-download-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false">
                                    <path d="M12 3v12m0 0 4-4m-4 4-4-4M5 19h14" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                                <span>Download land layout</span>
                            </a>
                        @endif
                    </article>
                    <article class="service-info-card service-location-card">
                        <h2>Location</h2>
                        @if($service->location)
                            <p>{{ $service->location }}</p>
                            <a href="{{ $service->location_map_url }}" target="_blank" rel="noopener noreferrer">Open location in Google Maps</a>
                        @else
                            <p>Location details will be shared when our team contacts you.</p>
                        @endif
                    </article>
                </div>
                <div class="col-lg-5">
                    <section class="site-visit-card" id="site-visit-form">
                        <span class="service-detail-eyebrow">Plan your visit</span>
                        <h2>Book a site visit</h2>
                        <p>Choose your preferred date and time. Our team will contact you to confirm availability.</p>
                        @if(session('status'))
                            <div class="site-visit-status" role="status">{{ session('status') }}</div>
                        @endif
                        @if($errors->any())
                            <div class="site-visit-error" role="alert">{{ $errors->first() }}</div>
                        @endif
                        <form method="POST" action="{{ route('services.site-visit.store', $service) }}" class="site-visit-form">
                            @csrf
                            <label for="visit-name">Name *</label>
                            <input id="visit-name" name="name" value="{{ old('name') }}" maxlength="150" autocomplete="name" required>

                            <label for="visit-phone">Phone *</label>
                            <input id="visit-phone" name="phone" type="tel" value="{{ old('phone') }}" maxlength="50" autocomplete="tel" required>

                            <label for="visit-email">Email *</label>
                            <input id="visit-email" name="email" type="email" value="{{ old('email') }}" maxlength="254" autocomplete="email" required>

                            <div class="site-visit-time-fields">
                                <div>
                                    <label for="visit-date">Preferred date *</label>
                                    <input id="visit-date" name="visit_date" type="date" min="{{ now('Asia/Kolkata')->toDateString() }}" value="{{ old('visit_date') }}" required>
                                </div>
                                <div>
                                    <label for="visit-time">Preferred time *</label>
                                    <input id="visit-time" name="visit_time" type="time" value="{{ old('visit_time') }}" required>
                                </div>
                            </div>

                            <label for="visit-message">Message (optional)</label>
                            <textarea id="visit-message" name="message" rows="3" maxlength="2000">{{ old('message') }}</textarea>
                            <button type="submit">Request site visit</button>
                        </form>
                    </section>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
