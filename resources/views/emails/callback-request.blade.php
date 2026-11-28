<h1>New callback request</h1>

<p><strong>Name:</strong> {{ $customerName }}</p>
<p><strong>Phone:</strong> {{ $phoneNumber }}</p>
@if ($customerEmail)
    <p><strong>Email:</strong> {{ $customerEmail }}</p>
@endif
<p><strong>Message:</strong></p>
<p>{!! nl2br(e($requestMessage)) !!}</p>
