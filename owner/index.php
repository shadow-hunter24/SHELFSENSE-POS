<?php
// Serve owner.html from its own sub-path so its PWA scope
// doesn't overlap with the cashier PWA.
readfile(__DIR__ . '/../owner.html');
