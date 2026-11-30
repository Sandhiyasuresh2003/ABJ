<!DOCTYPE html>
<html lang="en">
   <head>
      <!-- basic -->
      <meta charset="utf-8">
      <meta http-equiv="X-UA-Compatible" content="IE=edge">
      <!-- mobile metas -->
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <meta name="viewport" content="initial-scale=1, maximum-scale=1">
      <!-- site metas -->
      <title>Agropro</title>
      <meta name="keywords" content="">
      <meta name="description" content="">
      <meta name="author" content="">
      <!-- bootstrap css -->
      <link rel="stylesheet" href="{{ asset('templates/agropro/css/bootstrap.min.css') }}">
      <!-- style css -->
      <link rel="stylesheet" href="{{ asset('templates/agropro/css/style.css') }}">
      <!-- Responsive-->
      <link rel="stylesheet" href="{{ asset('templates/agropro/css/responsive.css') }}">
      <!-- fevicon -->
      <link rel="icon" href="{{ asset('templates/agropro/images/fevicon.png') }}" type="image/gif" />
      <!-- Tweaks for older IEs-->
      <link rel="stylesheet" href="{{ asset('templates/agropro/css/owl.carousel.min.css') }}">
      <link rel="stylesheet" href="https://netdna.bootstrapcdn.com/font-awesome/4.0.3/css/font-awesome.css">
      <link rel="stylesheet" href="{{ asset('templates/agropro/css/bootstrap-datepicker.min.css') }}">
      <!--[if lt IE 9]>
      <script src="https://oss.maxcdn.com/html5shiv/3.7.3/html5shiv.min.js"></script>
      <script src="https://oss.maxcdn.com/respond/1.4.2/respond.min.js"></script><![endif]-->
   </head>
   <!-- body -->
   <body class="main-layout inner_page">
      <!-- loader  -->
      <div class="loader_bg">
         <div class="loader"><img src="{{ asset('templates/agropro/images/loading.gif') }}" alt="#"/></div>
      </div>
      <!-- end loader -->
      <div class="full_bg">
         <!-- header -->
         <header class="header-area">
            <div class="container-fluid">
               <div class="row d_flex">
                  <div class="col-12">
                     <div class="logo">
                        <a href="{{ route('home') }}"><img src="{{ asset('images/abj-builders-logo.png') }}" alt="ABJ Builders" style="height:78px;width:auto;object-fit:contain"></a>
                     </div>
                  </div>
               </div>
            </div>
         </header>
         <!-- end header inner -->
      </div>
      <!-- contact -->
      <div class="contact">
         <div class="container">
            <div class="row">
               <div class="col-md-12 ">
                  <div class="titlepage text_align_center">
                     <span>Our Contact</span>
                     <h2>Requste A Call Back</h2>
                  </div>
               </div>
               <div class="col-md-8 offset-md-2">
                  @if (session('status'))
                     <div class="mb-4 text-center" role="status">{{ session('status') }}</div>
                  @endif
                  @if ($errors->any())
                     <div class="mb-4 text-center" role="alert">{{ $errors->first() }}</div>
                  @endif
                  <form id="request" class="main_form" method="POST" action="{{ route('callback-requests.store') }}">
                     @csrf
                     <div class="row">
                        <div class="col-md-12 ">
                           <input class="form_control" placeholder="Your Name" type="text" name="name" value="{{ old('name') }}" required>
                        </div>
                        <div class="col-md-12">
                           <input class="form_control" placeholder="Phone Number" type="tel" name="phone" value="{{ old('phone') }}" required>
                        </div>
                          <div class="col-md-12">
                           <input class="form_control" placeholder="Your Email" type="email" name="email" value="{{ old('email') }}">
                        </div>
                        <div class="col-md-12">
                           <textarea class="textarea" placeholder="Message" name="message" rows="5" required>{{ old('message') }}</textarea>
                        </div>
                        <div class="col-md-12">
                           <div class="group_btn">
                           <button class="send_btn" type="submit">Send</button>
                         </div>
                        </div>
                     </div>
                  </form>
               </div>
            </div>
         </div>
          <div class="map-responsive">
            <iframe src="https://www.google.com/maps?q=9.9229602%2C78.1490976&amp;z=17&amp;output=embed" width="600" height="430" frameborder="0" style="border:0; width: 100%;" title="ABJ Builders location" allowfullscreen=""></iframe>
         </div>
      </div>
      <!-- end contact -->
      <!-- Javascript files-->
      <script src="{{ asset('templates/agropro/js/jquery.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/bootstrap.bundle.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/jquery-3.0.0.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/owl.carousel.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/bootstrap-datepicker.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/custom.js') }}"></script>
   </body>
</html>