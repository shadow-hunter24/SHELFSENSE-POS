<?php
// Serve cashier.html from its own sub-path so its PWA scope
// doesn't overlap with the owner dashboard PWA.
readfile(__DIR__ . '/../cashier.html');
