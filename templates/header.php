<!DOCTYPE html>
<html lang="id">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Sistem Monitoring PAUD</title>

<!-- Bootstrap -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<!-- Bootstrap Icons -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">

<!-- Google Font -->
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>

*{
    margin:0;
    padding:0;
    box-sizing:border-box;
}

body{

    font-family:'Poppins',sans-serif;

    background:#F5F8FC;

    color:#2D3748;

}

/* Navbar */

.navbar{

    background:#fff;

    height:70px;

    box-shadow:0 2px 15px rgba(0,0,0,.05);

    padding:0 25px;

}

.sidebar{

    width:260px;

    background:#ffffff;

    border-right:1px solid #E5E7EB;

    padding-top:20px;

    position:sticky;
    top:0;
    height:100vh;
    align-self:flex-start;
    overflow-y:auto;
    flex-shrink:0;

}
/* Logo */

.logo{

    font-size:24px;

    font-weight:700;

    color:#2563EB;

    text-align:center;

    margin-bottom:30px;

}

/* Menu */

.sidebar a{

    display:flex;

    align-items:center;

    gap:12px;

    margin:8px 15px;

    padding:12px 18px;

    color:#4B5563;

    text-decoration:none;

    border-radius:12px;

    transition:.3s;

    font-weight:500;

}

.sidebar a i{

    font-size:18px;

}

/* Hover */

.sidebar a:hover{

    background:#2563EB;

    color:white;

}

/* Active */

.sidebar .active{

    background:#2563EB;

    color:white;

}

/* Content */

.content{

    flex:1;

    padding:30px;

}

/* Card */

.card{

    border:none;

    border-radius:18px;

    box-shadow:0 10px 30px rgba(0,0,0,.05);

}

/* Button */

.btn-primary{

    background:#2563EB;

    border:none;

    border-radius:10px;

    padding:10px 18px;

}

.btn-primary:hover{

    background:#1D4ED8;

}

/* Table */

.table{

    background:white;

    border-radius:15px;

    overflow:hidden;

}

.table thead{

    background:#EFF6FF;

}

/* Form */

.form-control,

.form-select{

    border-radius:10px;

    border:1px solid #D1D5DB;

    padding:10px;

}

.form-control:focus,

.form-select:focus{

    border-color:#2563EB;

    box-shadow:0 0 0 .15rem rgba(37,99,235,.15);

}

/* Badge */

.badge{

    border-radius:50px;

}

/* Scroll */

::-webkit-scrollbar{

    width:7px;

}

::-webkit-scrollbar-thumb{

    background:#2563EB;

    border-radius:20px;

}

/* Dashboard Card */

.stat-card{

    border-radius:18px;

    background:#fff;

    padding:25px;

    box-shadow:0 8px 25px rgba(0,0,0,.05);

    transition:.3s;

}

.stat-card:hover{

    transform:translateY(-5px);

}

.stat-icon{

    width:60px;

    height:60px;

    border-radius:15px;

    display:flex;

    align-items:center;

    justify-content:center;

    background:#DBEAFE;

    color:#2563EB;

    font-size:28px;

    margin-bottom:15px;

}

</style>

</head>

<body>