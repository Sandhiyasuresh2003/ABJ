<h1>New site visit request</h1>

<p><strong>Service:</strong> {{ $booking->service_title }}</p>
<p><strong>Name:</strong> {{ $booking->name }}</p>
<p><strong>Phone:</strong> {{ $booking->phone }}</p>
<p><strong>Email:</strong> {{ $booking->email }}</p>
<p><strong>Preferred visit date:</strong> {{ $booking->visit_date->format('d M Y') }}</p>
<p><strong>Preferred visit time:</strong> {{ substr($booking->visit_time, 0, 5) }}</p>
@if ($booking->message)
    <p><strong>Message:</strong></p>
    <p>{!! nl2br(e($booking->message)) !!}</p>
@endif
