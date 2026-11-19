<?php

/*
 * Solo se sobrescribe lo que difiere de la configuración por defecto de Livewire; el resto
 * se toma del paquete.
 */
return [

    /*
     * Layout de los componentes de página sin #[Layout] (p. ej. los de Ajustes). Livewire 4 usa
     * 'layouts::app' por defecto, que no existe en este proyecto.
     */
    'component_layout' => 'components.layouts.app',

];
