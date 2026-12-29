<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Marthin Tambunan | Personal Page</title>

    <link rel="stylesheet" href="members/m1/style.css?v=<?php echo filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body>
    <?php include dirname(__DIR__, 2) . '/app/partials/node_nav.php'; ?>
    <?php include dirname(__DIR__, 2) . '/app/partials/served_by.php'; ?>

    <header class="navbar">
        <a href="#home" class="logo" aria-label="Marthin Tambunan - Home">
            <span class="logo-mark" aria-hidden="true">
                <span class="logo-letter logo-letter-m">M</span>
                <span class="logo-letter logo-letter-t">T</span>
            </span>
            <span class="logo-name">
                <span>Marthin</span>
                <span class="logo-last-name">Tambunan</span>
            </span>
        </a>

        <nav>
            <a href="#home">Home</a>
            <a href="#education">Education</a>
            <a href="#experience">Experience</a>
            <a href="#skills">Skills</a>
            <a href="#contact">Contact</a>
            <a href="app/?from=m1">Dashboard</a>
        </nav>
    </header>

    <main>
        <section id="home" class="hero">
            <div class="hero-text">
                <p class="greeting">Marthin Tambunan, NIM 103012580055</p>

                <h1>Informatics student, UI/UX designer, <span>front-end developer</span></h1>

                <p class="nim">Telkom University</p>

                <h2>Building usable interfaces for real products</h2>

                <p class="description">
                    Informatics student at Telkom University working on UI/UX design,
                    front-end development, and software development. Built Martel Asphalt
                    and KulinerKuy with Figma and Laravel. Previously Frontend Developer
                    Intern at PT Karya Murni Perkasa, now Managing Director at CV. Bukit Tjahaya.
                </p>

                <a href="#education" class="button">See education and projects</a>
            </div>

            <div class="hero-image">
                <img
                    src="members/m1/images/marthin1.jpg"
                    alt="Foto profil Marthin Tambunan"
                    class="profile-photo"
                    width="420"
                    height="420"
                    fetchpriority="high"
                >
            </div>
        </section>

        <section id="education" class="section section-alt">
            <div class="education-skills-layout">
                <div class="education-column">
                    <p class="section-label">MY BACKGROUND</p>
                    <h2>Education</h2>

                    <div class="education-grid">
                        <article class="education-card">
                            <p class="education-category">Undergraduate Program</p>
                            <h3>Bachelor's Degree in Informatics</h3>
                            <p class="education-date">2025 &ndash; Present</p>
                            <p class="education-campus">Telkom University</p>
                        </article>

                        <article class="education-card">
                            <p class="education-category">Diploma Program</p>
                            <h3>Diploma in Application Software Engineering</h3>
                            <p class="education-date">2022 &ndash; 2025</p>
                            <p class="education-campus">Telkom University</p>
                        </article>
                    </div>
                </div>

                <aside id="skills" class="skills-panel">
                    <p class="section-label">TOOLS AND STRENGTHS</p>
                    <h2>My Skills</h2>

                    <div class="skills-container">
                        <span class="skill">HTML</span>
                        <span class="skill">CSS</span>
                        <span class="skill">JavaScript</span>
                        <span class="skill">PHP</span>
                        <span class="skill">MySQL</span>
                        <span class="skill">Problem Solving</span>
                    </div>
                </aside>
            </div>
        </section>

        <section id="experience" class="section">
            <p class="section-label">PROJECTS</p>
            <h2>Selected projects</h2>

            <p class="section-description experience-intro">
                Course and internship work in web development, mobile app design,
                and digital business tools.
            </p>

            <div class="experience-grid">
                <article class="experience-card">
                    <figure class="project-image">
                        <button type="button" class="project-image-button" aria-label="Perbesar gambar Martel Asphalt">
                            <img
                                src="members/m1/images/martel-asphalt.png"
                                alt="Tampilan website Martel Asphalt"
                                loading="lazy"
                            >
                            <span class="project-image-hint" aria-hidden="true">View</span>
                        </button>
                    </figure>

                    <p class="project-category">Web Development</p>
                    <h3>Martel Asphalt</h3>
                    <p class="project-date">Sep 2024 &ndash; Feb 2025</p>
                    <p class="project-description">
                        An integrated construction-services platform for road
                        paving and professional heavy-equipment rental in Sumatra.
                    </p>

                    <p class="project-meta">PT Karya Murni Perkasa</p>

                    <div class="experience-skills" aria-label="Skills used">
                        <span>Front-End Design</span>
                        <span>Front-End Coding</span>
                    </div>

                    <a href="https://www.linkedin.com/in/marthin-tambunan-98842829b/"
                       target="_blank" rel="noopener noreferrer"
                       class="project-link">Project details on LinkedIn</a>
                </article>

                <article class="experience-card">
                    <figure class="project-image project-image-contain">
                        <button type="button" class="project-image-button" aria-label="Perbesar gambar KulinerKuy">
                            <img
                                src="members/m1/images/kulinarkuy.png"
                                alt="Tampilan aplikasi KulinerKuy"
                                loading="lazy"
                            >
                            <span class="project-image-hint" aria-hidden="true">View</span>
                        </button>
                    </figure>

                    <p class="project-category">Mobile App Design</p>
                    <h3>KulinerKuy</h3>
                    <p class="project-date">UI/UX Project</p>
                    <p class="project-description">
                        An intuitive mobile app that helps culinary enthusiasts
                        discover, organize, and explore popular dining spots in Bandung.
                    </p>

                    <div class="experience-skills" aria-label="Skills used">
                        <span>Figma</span>
                        <span>User Interface Design</span>
                    </div>

                    <a href="https://www.linkedin.com/in/marthin-tambunan-98842829b/"
                       target="_blank" rel="noopener noreferrer"
                       class="project-link">Project details on LinkedIn</a>
                </article>

                <article class="experience-card">
                    <figure class="project-image">
                        <button type="button" class="project-image-button" aria-label="Perbesar gambar TJAHAYABIZ">
                            <img
                                src="members/m1/images/tjahaya-biz.png"
                                alt="Tampilan website TJAHAYABIZ"
                                loading="lazy"
                            >
                            <span class="project-image-hint" aria-hidden="true">View</span>
                        </button>
                    </figure>

                    <p class="project-category">B2B Web Application</p>
                    <h3>TJAHAYABIZ</h3>
                    <p class="project-date">Business Digitalization</p>
                    <p class="project-description">
                        A platform for product information, pricing, ordering,
                        inventory management, and administration for CV Bukit Tjahaya.
                    </p>

                    <p class="project-meta">Contributor: Samuel</p>

                    <div class="experience-skills" aria-label="Skills used">
                        <span>UI Design</span>
                        <span>Front-End Design</span>
                    </div>

                    <a href="https://www.linkedin.com/in/marthin-tambunan-98842829b/"
                       target="_blank" rel="noopener noreferrer"
                       class="project-link">Project details on LinkedIn</a>
                </article>
            </div>

        </section>
        <section id="aplikasi-bersama" class="section">
            <p class="section-label">SHARED APP</p>
            <h2>Penghitung Kunjungan Terdistribusi</h2>

            <p class="section-description">
                Aplikasi bersama Kelompok 9 tersemat langsung di halaman ini.
                Lihat statistik kunjungan lintas server, isi buku tamu check-in,
                dan pantau riwayat kunjungan.
            </p>

            <a href="app/?from=m1" class="button app-fullscreen-button">Open full dashboard</a>

            <div class="app-embed-shell">
                <iframe
                    id="m1AppFrame"
                    class="app-embed-frame"
                    src="app/index.php?embed=1&amp;from=m1"
                    data-open="app/?from=m1"
                    width="100%"
                    height="280"
                    title="Aplikasi Bersama: Penghitung Kunjungan dan Form Check-in Kelompok 9"
                    loading="lazy"
                ></iframe>
            </div>
            <p class="app-embed-hint">Gulir pratinjau untuk melihat isi. Klik pratinjau untuk membuka aplikasi penuh.</p>
        </section>


        <section id="contact" class="section section-alt">
            <p class="section-label">CONTACT</p>
            <h2>Get in touch</h2>

            <p class="section-description">
                Reach me on LinkedIn for collaboration, project work, or internships.
            </p>

            <a
                href="https://www.linkedin.com/in/marthin-tambunan-98842829b/"
                target="_blank"
                rel="noopener noreferrer"
                class="button"
            >
                Visit LinkedIn
            </a>
        </section>
    </main>

    <footer>
        <p>
            &copy; <?php echo date("Y"); ?>
            Marthin Tambunan. Built with HTML, CSS, and PHP.
        </p>
    </footer>

    <div
        id="projectLightbox"
        class="image-lightbox"
        role="dialog"
        aria-modal="true"
        aria-label="Project image preview"
        aria-hidden="true"
        hidden
    >
        <button type="button" class="lightbox-close" aria-label="Tutup gambar">&times;</button>
        <div class="lightbox-content">
            <img id="lightboxImage" src="" alt="">
            <p id="lightboxCaption"></p>
        </div>
    </div>

    <script src="members/m1/main.js?v=<?php echo filemtime(__DIR__ . '/main.js'); ?>"></script>
</body>
</html>
