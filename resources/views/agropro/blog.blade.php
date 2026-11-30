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
   <body class="main-layout inner_page blog_page">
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
      <!-- news -->
      <div class="news">
         <div class="container">
            <div class="row">
               <div class="col-md-12">
                  <div class="titlepage text_align_left">
                     <span>Our</span>
                     <h2>Latest Blog</h2>
                  </div>
               </div>
            </div>
            <div class="row">
               <div class=" col-md-4">
                  <div class="latest">
                     <figure><img src="{{ asset('templates/agropro/images/news1.jpg') }}" alt="#"/></figure>
                     <span>15<br>  March</span>
                     <div class="nostrud">
                        <h3>Alteration in somer</h3>
                        <p>has a more-or-less normal distribution of letters, as opposed to using 'Content here, content here', making iteditors </p>
                        <a class="read_more" href="{{ url('agropro/news.html') }}">Read More</a>
                     </div>
                  </div>
               </div>
               <div class=" col-md-4">
                  <div class="latest box_desho">
                     <figure><img src="{{ asset('templates/agropro/images/news2.jpg') }}" alt="#"/></figure>
                     <span>15<br> March</span>
                     <div class="nostrud">
                        <h3>Alteration in somer</h3>
                        <p>has a more-or-less normal distribution of letters, as opposed to using 'Content here, content here', making iteditors </p>
                        <a class="read_more" href="{{ url('agropro/news.html') }}">Read More</a>
                     </div>
                  </div>
               </div>
              <div class=" col-md-4">
                  <div class="latest">
                     <figure><img src="{{ asset('templates/agropro/images/news3.jpg') }}" alt="#"/></figure>
                     <span>15<br> March</span>
                     <div class="nostrud">
                        <h3>Alteration in somer</h3>
                        <p>has a more-or-less normal distribution of letters, as opposed to using 'Content here, content here', making iteditors </p>
                        <a class="read_more" href="{{ url('agropro/news.html') }}">Read More</a>
                     </div>
                  </div>
               </div>
            </div>
         </div>
      </div>
      <!-- end news -->
      <!-- Javascript files-->
      <script src="{{ asset('templates/agropro/js/jquery.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/bootstrap.bundle.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/jquery-3.0.0.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/owl.carousel.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/bootstrap-datepicker.min.js') }}"></script>
      <script src="{{ asset('templates/agropro/js/custom.js') }}"></script>
   </body>
</html>