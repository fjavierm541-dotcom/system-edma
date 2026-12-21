<section class="edma-campus-home" id="campus-edma">

    <div class="edma-container">

        <div class="edma-campus-home__layout">

            {{-- Contenido --}}
            <div
                class="edma-campus-home__content edma-reveal"
                data-reveal="left"
            >

                <span class="edma-section-eyebrow">
                    Campus EDMA
                </span>

                <h2 class="edma-campus-home__title">
                    Tu aprendizaje también
                    <span>continúa en línea.</span>
                </h2>

                <p class="edma-campus-home__description">
                    Campus EDMA complementa tu experiencia académica con un
                    entorno digital diseñado para acceder a recursos, actividades
                    y herramientas que acompañan tu formación.
                </p>

                <div class="edma-campus-home__features">

                    <article class="edma-campus-feature">

                        <span>
                            <i class="bi bi-journal-richtext"></i>
                        </span>

                        <div>
                            <strong>Recursos académicos</strong>

                            <small>
                                Materiales organizados para acompañar cada nivel.
                            </small>
                        </div>

                    </article>

                    <article class="edma-campus-feature">

                        <span>
                            <i class="bi bi-clipboard-check-fill"></i>
                        </span>

                        <div>
                            <strong>Actividades y evaluaciones</strong>

                            <small>
                                Sigue tu proceso académico desde un mismo espacio.
                            </small>
                        </div>

                    </article>

                    <article class="edma-campus-feature">

                        <span>
                            <i class="bi bi-cloud-check-fill"></i>
                        </span>

                        <div>
                            <strong>Disponible donde estés</strong>

                            <small>
                                Accede a tu experiencia académica desde internet.
                            </small>
                        </div>

                    </article>

                </div>

                <div class="edma-campus-home__actions">

                    <a
                        href="{{ route('campus.login') }}"
                        class="edma-campus-home__button"
                    >
                        Campus EDMA

                        <i class="bi bi-arrow-up-right"></i>
                    </a>

                    <span class="edma-campus-home__status">
                        <span></span>
                        Acceso para estudiantes
                    </span>

                </div>

            </div>


            {{-- Experiencia visual --}}
            <div
                class="edma-campus-home__visual edma-reveal"
                data-reveal="right"
            >

                <div
                    class="edma-campus-home__orb edma-campus-home__orb--one"
                    aria-hidden="true"
                ></div>

                <div
                    class="edma-campus-home__orb edma-campus-home__orb--two"
                    aria-hidden="true"
                ></div>


                {{-- Tablet --}}
                <div class="edma-campus-device">

                    <div class="edma-campus-device__top">

                        <span class="edma-campus-device__camera"></span>

                    </div>

                    <div class="edma-campus-device__screen">

                        {{-- Header simulado --}}
                        <div class="edma-campus-screen__header">

                            <div class="edma-campus-screen__brand">

                                <span>
                                    E
                                </span>

                                <div>
                                    <strong>Campus EDMA</strong>
                                    <small>Mi aprendizaje</small>
                                </div>

                            </div>

                            <span class="edma-campus-screen__avatar">
                                <i class="bi bi-person-fill"></i>
                            </span>

                        </div>


                        {{-- Contenido simulado --}}
                        <div class="edma-campus-screen__welcome">

                            <small>Bienvenido</small>

                            <strong>
                                Continúa aprendiendo
                            </strong>

                        </div>


                        <div class="edma-campus-screen__progress">

                            <div class="edma-campus-screen__progress-head">

                                <span>Progreso del nivel</span>

                                <strong>68%</strong>

                            </div>

                            <div class="edma-campus-screen__bar">

                                <span></span>

                            </div>

                        </div>


                        <div class="edma-campus-screen__cards">

                            <article>

                                <span>
                                    <i class="bi bi-book-fill"></i>
                                </span>

                                <small>Contenido</small>

                                <strong>Mis recursos</strong>

                            </article>

                            <article>

                                <span>
                                    <i class="bi bi-check2-square"></i>
                                </span>

                                <small>Actividades</small>

                                <strong>Pendientes</strong>

                            </article>

                        </div>


                        <div class="edma-campus-screen__lesson">

                            <div>

                                <small>Próxima actividad</small>

                                <strong>
                                    Speaking Practice
                                </strong>

                            </div>

                            <span>
                                <i class="bi bi-arrow-right"></i>
                            </span>

                        </div>

                    </div>

                </div>


                {{-- Tarjeta flotante 1 --}}
                <div class="edma-campus-floating edma-campus-floating--progress">

                    <span class="edma-campus-floating__icon">
                        <i class="bi bi-graph-up-arrow"></i>
                    </span>

                    <div>
                        <small>Tu progreso</small>
                        <strong>Siempre visible</strong>
                    </div>

                </div>


                {{-- Tarjeta flotante 2 --}}
                <div class="edma-campus-floating edma-campus-floating--online">

                    <span class="edma-campus-floating__status"></span>

                    <div>
                        <small>Campus EDMA</small>
                        <strong>Experiencia digital</strong>
                    </div>

                </div>

            </div>

        </div>

    </div>

</section>
