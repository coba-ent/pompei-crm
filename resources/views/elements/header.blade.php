  <div class="header">
      <div class="header-content">
          <nav class="navbar navbar-expand">
              <div class="collapse navbar-collapse justify-content-end">
                  <ul class="navbar-nav header-right">
                      @can('mensajeria.ver')
                      {{-- Campanita de mensajes de Mercado Libre: la pinta mensajes-topbar.js. Es la que tenía
                           Monitoreo (spec 073), que estaba oculta por repetir el indicador de abajo. --}}
                      <li class="nav-item dropdown notification_dropdown">
                          <a class="nav-link position-relative" href="javascript:void(0);" data-bs-toggle="dropdown"
                              data-bs-auto-close="outside" id="notif-mensajes-toggle" title="Mensajes de Mercado Libre">
                              <svg xmlns="http://www.w3.org/2000/svg" width="25" height="25" viewBox="0 0 25 25"
                                  fill="none">
                                  <path
                                      d="M5.10317 19.6315C4.85704 19.6315 4.65213 19.5493 4.48844 19.3848C4.32476 19.2202 4.24292 19.0162 4.24292 18.7725C4.24292 18.5289 4.32476 18.3263 4.48844 18.1647C4.65213 18.0031 4.85616 17.9223 5.10055 17.9223H6.39672V10.4397C6.39672 9.03281 6.81719 7.75736 7.65814 6.61333C8.49908 5.4693 9.61249 4.7488 10.9984 4.45185V3.75925C10.9984 3.34602 11.1438 3.00394 11.4346 2.733C11.7255 2.46209 12.0786 2.32663 12.4941 2.32663C12.9096 2.32663 13.2647 2.46209 13.5595 2.733C13.8542 3.00394 14.0016 3.34602 14.0016 3.75925V4.45185C15.3915 4.7488 16.5111 5.4693 17.3603 6.61333C18.2096 7.75736 18.6342 9.03281 18.6342 10.4397V17.9223H19.9054C20.1453 17.9223 20.3483 18.0045 20.5142 18.1691C20.6801 18.3336 20.763 18.5377 20.763 18.7813C20.763 19.0249 20.6801 19.2276 20.5142 19.3891C20.3483 19.5507 20.1453 19.6315 19.9054 19.6315H5.10317ZM12.503 22.6495C11.9559 22.6495 11.4773 22.449 11.0673 22.0479C10.6572 21.6469 10.4522 21.1648 10.4522 20.6016H14.5538C14.5538 21.1676 14.3525 21.6504 13.95 22.05C13.5474 22.4496 13.0651 22.6495 12.503 22.6495V22.6495ZM8.09999 17.9223H16.925V10.4397C16.925 9.18966 16.5042 8.13549 15.6625 7.27716C14.8208 6.41882 13.7792 5.98966 12.5375 5.98966C11.2958 5.98966 10.2458 6.41882 9.38749 7.27716C8.52916 8.13549 8.09999 9.18966 8.09999 10.4397V17.9223Z"
                                      fill="black" />
                              </svg>
                              <span class="badge bg-danger rounded-pill position-absolute d-none" id="notif-mensajes-badge"
                                  style="top:0; right:0; font-size:.6rem;">0</span>
                          </a>
                          <div class="dropdown-menu dropdown-menu-end notif-mensajes-panel">
                              <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                  <h6 class="mb-0">Mensajes sin contestar</h6>
                                  <a href="javascript:void(0);" class="small d-none" id="notif-mensajes-marcar">Marcar como leídos</a>
                              </div>
                              <div class="widget-timeline dz-scroll style-1 p-3 height370">
                                  <p class="text-muted text-center py-4 mb-0" id="notif-mensajes-vacio">No hay mensajes sin contestar.</p>
                                  <ul class="timeline" id="notif-mensajes-lista"></ul>
                              </div>
                              <div class="p-2 border-top text-center">
                                  <a href="{{ route('mensajeria.index') }}" class="small">Ver todos los mensajes</a>
                              </div>
                          </div>
                      </li>
                      @endcan

                      @can('mensajeria.ver')
                      {{-- Reclamos de Mercado Libre (spec 134): tareas pendientes, no novedades. El número son los
                           reclamos que esperan a Pompei y no baja con "visto". Lo pinta reclamos-topbar.js. --}}
                      <li class="nav-item dropdown notification_dropdown">
                          <a class="nav-link position-relative" href="javascript:void(0);" data-bs-toggle="dropdown"
                              data-bs-auto-close="outside" id="reclamos-topbar-toggle" title="Reclamos de Mercado Libre">
                              <i class="fas fa-triangle-exclamation" style="font-size:1.25rem;color:#000;"></i>
                              <span class="badge bg-danger rounded-pill position-absolute d-none" id="reclamos-topbar-badge"
                                  style="top:0; right:0; font-size:.6rem;">0</span>
                          </a>
                          <div class="dropdown-menu dropdown-menu-end notif-mensajes-panel">
                              <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                  <h6 class="mb-0">Reclamos que esperan a Pompei</h6>
                                  <a href="javascript:void(0);" class="small d-none" id="reclamos-topbar-marcar">Marcar como vistos</a>
                              </div>
                              <div class="widget-timeline dz-scroll style-1 p-3 height370">
                                  <p class="text-muted text-center py-4 mb-0" id="reclamos-topbar-vacio">No hay reclamos pendientes.</p>
                                  <ul class="timeline" id="reclamos-topbar-lista"></ul>
                              </div>
                              <div class="p-2 border-top text-center">
                                  <a href="{{ route('mensajeria.reclamos.index') }}" class="small">Ver todos los reclamos</a>
                              </div>
                          </div>
                      </li>
                      @endcan

                      @can('monitoreo.ver')
                      {{-- Indicador de Monitoreo (spec 073): se resalta sólo cuando hay algo que atender --}}
                      <li class="nav-item dropdown notification_dropdown">
                          <a class="nav-link position-relative" href="javascript:void(0);" data-bs-toggle="dropdown" id="monitoreo-indicador-toggle" title="Monitoreo">
                              <i class="fas fa-gauge-high"></i>
                              <span class="badge bg-warning rounded-pill position-absolute d-none" id="monitoreo-indicador-badge"
                                  style="top:0; right:0; font-size:.6rem;">!</span>
                          </a>
                          <div class="dropdown-menu dropdown-menu-end p-3" style="min-width:320px;" id="monitoreo-indicador-panel">
                              <p class="text-muted text-center mb-0" id="monitoreo-indicador-vacio">Todo en orden.</p>
                          </div>
                      </li>
                      @endcan
                      <li class="nav-item dropdown notification_dropdown ">
                          <a class="nav-link dz-fullscreen" href="javascript:void(0);">
                              <svg width="19" height="19" viewBox="0 0 19 19" fill="none"
                                  xmlns="http://www.w3.org/2000/svg">
                                  <path
                                      d="M1.56896 18.5C1.26722 18.5 1.01362 18.3973 0.808174 18.1918C0.602725 17.9864 0.5 17.7328 0.5 17.431V13.1751C0.5 12.8734 0.603248 12.6198 0.809743 12.4143C1.01624 12.2089 1.27114 12.1062 1.57445 12.1062C1.87774 12.1062 2.1308 12.2089 2.33364 12.4143C2.53647 12.6198 2.63789 12.8734 2.63789 13.1751V16.3621H5.8249C6.12664 16.3621 6.38024 16.4654 6.58569 16.6719C6.79111 16.8784 6.89383 17.1333 6.89383 17.4366C6.89383 17.7399 6.79111 17.9929 6.58569 18.1957C6.38024 18.3986 6.12664 18.5 5.8249 18.5H1.56896ZM1.56344 6.90133C1.26015 6.90133 1.00709 6.79861 0.804251 6.59319C0.601417 6.38774 0.5 6.13414 0.5 5.8324V1.57646C0.5 1.27472 0.602725 1.01987 0.808174 0.811908C1.01362 0.603969 1.26722 0.5 1.56896 0.5H5.8249C6.12664 0.5 6.38024 0.604504 6.58569 0.813509C6.79111 1.02249 6.89383 1.27864 6.89383 1.58195C6.89383 1.88524 6.79111 2.1383 6.58569 2.34114C6.38024 2.54397 6.12664 2.64539 5.8249 2.64539H2.63789V5.8324C2.63789 6.13414 2.53464 6.38774 2.32814 6.59319C2.12165 6.79861 1.86675 6.90133 1.56344 6.90133ZM13.1676 18.5C12.8659 18.5 12.6123 18.3968 12.4068 18.1903C12.2014 17.9838 12.0987 17.7289 12.0987 17.4256C12.0987 17.1223 12.2014 16.8692 12.4068 16.6664C12.6123 16.4635 12.8659 16.3621 13.1676 16.3621H16.3546V13.1751C16.3546 12.8734 16.4579 12.6198 16.6644 12.4143C16.8709 12.2089 17.1258 12.1062 17.4291 12.1062C17.7324 12.1062 17.9867 12.2089 18.192 12.4143C18.3973 12.6198 18.5 12.8734 18.5 13.1751V17.431C18.5 17.7328 18.396 17.9864 18.1881 18.1918C17.9801 18.3973 17.7253 18.5 17.4235 18.5H13.1676ZM17.4181 6.90133C17.1148 6.90133 16.8617 6.79861 16.6589 6.59319C16.456 6.38774 16.3546 6.13414 16.3546 5.8324V2.64539H13.1676C12.8659 2.64539 12.6123 2.54214 12.4068 2.33564C12.2014 2.12915 12.0987 1.87424 12.0987 1.57093C12.0987 1.26765 12.2014 1.01333 12.4068 0.807986C12.6123 0.602662 12.8659 0.5 13.1676 0.5H17.4235C17.7253 0.5 17.9801 0.603969 18.1881 0.811908C18.396 1.01987 18.5 1.27472 18.5 1.57646V5.8324C18.5 6.13414 18.3955 6.38774 18.1865 6.59319C17.9775 6.79861 17.7214 6.90133 17.4181 6.90133Z"
                                      fill="black" />
                              </svg>
                          </a>
                      </li>
                      <li class="nav-item ps-3">
                          <div class="dropdown header-profile2">
                              <a class="nav-link p-0" href="javascript:void(0);" role="button"
                                  data-bs-toggle="dropdown" aria-expanded="false">
                                  <div class="header-info2 d-flex align-items-center">
                                      <div class="header-media d-flex align-items-center justify-content-center bg-light rounded-circle"
                                          style="width:40px; height:40px;">
                                          <i class="fas fa-user text-primary"></i>
                                      </div>
                                  </div>
                              </a>
                              <div class="dropdown-menu dropdown-menu-end">
                                  <div class="card border-0 mb-0">
                                      <div class="card-header py-2">
                                          <div class="products">
                                              <div
                                                  class="avatar avatar-md d-flex align-items-center justify-content-center bg-light rounded-circle">
                                                  <i class="fas fa-user text-primary"></i>
                                              </div>
                                              <div>
                                                  <h6>{{ auth()->user()->name }}</h6>
                                              </div>
                                          </div>
                                      </div>
                                      <div class="card-body px-0 py-2">
                                          @if (auth()->user()->esAdmin())
                                              <a href="{{ route('configuracion.mi-perfil.index') }}"
                                                  class="dropdown-item ai-icon ">
                                                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                                      xmlns="http://www.w3.org/2000/svg">
                                                      <path fill-rule="evenodd" clip-rule="evenodd"
                                                          d="M11.9848 15.3462C8.11714 15.3462 4.81429 15.931 4.81429 18.2729C4.81429 20.6148 8.09619 21.2205 11.9848 21.2205C15.8524 21.2205 19.1543 20.6348 19.1543 18.2938C19.1543 15.9529 15.8733 15.3462 11.9848 15.3462Z"
                                                          stroke="var(--primary)" stroke-width="1.5"
                                                          stroke-linecap="round" stroke-linejoin="round" />
                                                      <path fill-rule="evenodd" clip-rule="evenodd"
                                                          d="M11.9848 12.0059C14.5229 12.0059 16.58 9.94779 16.58 7.40969C16.58 4.8716 14.5229 2.81445 11.9848 2.81445C9.44667 2.81445 7.38857 4.8716 7.38857 7.40969C7.38 9.93922 9.42381 11.9973 11.9524 12.0059H11.9848Z"
                                                          stroke="var(--primary)" stroke-width="1.42857"
                                                          stroke-linecap="round" stroke-linejoin="round" />
                                                  </svg>

                                                  <span class="ms-2">Empresa</span>
                                              </a>
                                              <a href="{{ route('configuracion.index') }}"
                                                  class="dropdown-item ai-icon ">
                                                  <svg width="20" height="20" viewBox="0 0 16 16" fill="none"
                                                      xmlns="http://www.w3.org/2000/svg">
                                                      <path
                                                          d="M7.068.727c.243-.97 1.62-.97 1.864 0l.071.286a.96.96 0 0 0 1.622.434l.205-.211c.695-.719 1.888-.03 1.613.931l-.08.284a.96.96 0 0 0 1.187 1.187l.283-.081c.96-.275 1.65.918.931 1.613l-.211.205a.96.96 0 0 0 .434 1.622l.286.071c.97.243.97 1.62 0 1.864l-.286.071a.96.96 0 0 0-.434 1.622l.211.205c.719.695.03 1.888-.931 1.613l-.284-.08a.96.96 0 0 0-1.187 1.187l.081.283c.275.96-.918 1.65-1.613.931l-.205-.211a.96.96 0 0 0-1.622.434l-.071.286c-.243.97-1.62.97-1.864 0l-.071-.286a.96.96 0 0 0-1.622-.434l-.205.211c-.695.719-1.888.03-1.613-.931l.08-.284a.96.96 0 0 0-1.186-1.187l-.284.081c-.96.275-1.65-.918-.931-1.613l.211-.205a.96.96 0 0 0-.434-1.622l-.286-.071c-.97-.243-.97-1.62 0-1.864l.286-.071a.96.96 0 0 0 .434-1.622l-.211-.205c-.719-.695-.03-1.888.931-1.613l.284.08a.96.96 0 0 0 1.187-1.186l-.081-.284c-.275-.96.918-1.65 1.613-.931l.205.211a.96.96 0 0 0 1.622-.434l.071-.286zM12.973 8.5H8.25l-2.834 3.779A4.998 4.998 0 0 0 12.973 8.5zm0-1a4.998 4.998 0 0 0-7.557-3.779l2.834 3.78h4.723zM5.048 3.967c-.03.021-.058.043-.087.065l.087-.065zm-.431.355A4.984 4.984 0 0 0 3.002 8c0 1.455.622 2.765 1.615 3.678L7.375 8 4.617 4.322zm.344 7.646l.087.065-.087-.065z"
                                                          fill="var(--primary)" />
                                                  </svg>
                                                  <span class="ms-2">Configuración &amp; Ajustes</span>
                                              </a>
                                          @endif
                                          @can('auditoria.ver')
                                              <a href="{{ route('auditoria.index') }}" class="dropdown-item ai-icon ">
                                                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none"
                                                      xmlns="http://www.w3.org/2000/svg">
                                                      <path d="M9 11L12 14L22 4" stroke="var(--primary)"
                                                          stroke-width="1.5" stroke-linecap="round"
                                                          stroke-linejoin="round" />
                                                      <path
                                                          d="M21 12V17.8C21 18.9201 21 19.4802 20.782 19.908C20.5903 20.2843 20.2843 20.5903 19.908 20.782C19.4802 21 18.9201 21 17.8 21H6.2C5.0799 21 4.51984 21 4.09202 20.782C3.71569 20.5903 3.40973 20.2843 3.21799 19.908C3 19.4802 3 18.9201 3 17.8V6.2C3 5.0799 3 4.51984 3.21799 4.09202C3.40973 3.71569 3.71569 3.40973 4.09202 3.21799C4.51984 3 5.0799 3 6.2 3H15"
                                                          stroke="var(--primary)" stroke-width="1.5"
                                                          stroke-linecap="round" stroke-linejoin="round" />
                                                  </svg>
                                                  <span class="ms-2">Auditoría</span>
                                              </a>
                                          @endcan
                                          @can('monitoreo.ver')
                                              <a href="{{ route('monitoreo.index') }}" class="dropdown-item ai-icon ">
                                                  <i class="fas fa-gauge-high text-primary"></i>
                                                  <span class="ms-2">Monitoreo</span>
                                              </a>
                                          @endcan
                                      </div>
                                      <div class="card-footer px-0 py-2">
                                          <form method="POST" action="{{ route('logout') }}">
                                              @csrf
                                              <button type="submit" class="dropdown-item ai-icon text-danger">
                                                  <svg xmlns="http://www.w3.org/2000/svg" width="18"
                                                      height="18" viewBox="0 0 24 24" fill="none"
                                                      stroke="#E55555" stroke-width="2" stroke-linecap="round"
                                                      stroke-linejoin="round">
                                                      <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                                      <polyline points="16 17 21 12 16 7"></polyline>
                                                      <line x1="21" y1="12" x2="9"
                                                          y2="12"></line>
                                                  </svg>
                                                  <span class="ms-2">Cerrar Sesión</span>
                                              </button>
                                          </form>
                                      </div>
                                  </div>

                              </div>
                          </div>
                      </li>
                      @php
                          $icon = config('dz.pagelevel.' . $CurrentPage . '.sidebar-add-icon');
                      @endphp
                      @if ($icon == true)
                          <li class="nav-item dropdown notification_dropdown sidebar-close">
                              <a class="nav-link" href="javascript:void(0);">
                                  <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24"
                                      viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                      stroke-linecap="round" stroke-linejoin="round"
                                      class="feather feather-chevron-right">
                                      <polyline points="9 18 15 12 9 6"></polyline>
                                  </svg>
                              </a>
                          </li>
                      @endif
                  </ul>
              </div>
          </nav>
      </div>
  </div>
