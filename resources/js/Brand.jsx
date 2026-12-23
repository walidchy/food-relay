import React from 'react';

/** A fruit sticker with an arrow: food that is passed on. */
export function Mark({ size = 40 }) {
  return <svg className="brand-mark" width={size} height={size} viewBox="0 0 100 100" aria-hidden="true" focusable="false">
    <path fill="#e5482d" d="M50.0 1.0L52.5 1.8L54.9 3.9L57.0 6.0L59.1 7.2L61.5 7.0L64.3 5.9L67.3 5.0L69.9 5.2L71.9 7.0L73.2 9.8L74.3 12.6L75.7 14.6L78.0 15.4L81.0 15.5L84.1 15.9L86.4 17.2L87.5 19.6L87.5 22.7L87.4 25.7L87.9 28.1L89.7 29.8L92.4 31.1L95.0 32.7L96.6 34.9L96.6 37.5L95.4 40.4L94.0 43.0L93.6 45.4L94.5 47.7L96.4 50.0L98.2 52.5L98.7 55.1L97.6 57.5L95.4 59.6L93.0 61.5L91.7 63.5L91.6 66.0L92.4 68.9L93.0 71.9L92.4 74.5L90.5 76.3L87.5 77.3L84.6 78.0L82.5 79.3L81.5 81.5L81.0 84.5L80.4 87.5L78.8 89.6L76.3 90.5L73.2 90.2L70.2 89.7L67.8 90.0L66.0 91.6L64.3 94.1L62.5 96.6L60.2 97.9L57.5 97.6L54.9 96.1L52.3 94.5L50.0 93.8L47.7 94.5L45.1 96.1L42.5 97.6L39.8 97.9L37.5 96.6L35.7 94.1L34.0 91.6L32.2 90.0L29.8 89.7L26.8 90.2L23.7 90.5L21.2 89.6L19.6 87.5L19.0 84.5L18.5 81.5L17.5 79.3L15.4 78.0L12.5 77.3L9.5 76.3L7.6 74.5L7.0 71.9L7.6 68.9L8.4 66.0L8.3 63.5L7.0 61.5L4.6 59.6L2.4 57.5L1.3 55.1L1.8 52.5L3.6 50.0L5.5 47.7L6.4 45.4L6.0 43.0L4.6 40.4L3.4 37.5L3.4 34.9L5.0 32.7L7.6 31.1L10.3 29.8L12.1 28.1L12.6 25.7L12.5 22.7L12.5 19.6L13.6 17.2L15.9 15.9L19.0 15.5L22.0 15.4L24.3 14.6L25.7 12.6L26.8 9.8L28.1 7.0L30.1 5.2L32.7 5.0L35.7 5.9L38.5 7.0L40.9 7.2L43.0 6.0L45.1 3.9L47.5 1.8Z" />
    <path d="M26 63h40M50 46l17 17-17 17" fill="none" stroke="#fff" strokeWidth="10.500" strokeLinecap="round" strokeLinejoin="round" />
    <path d="M27 42c-2-14 8-24 25-24 1 14-9 25-25 24Z" fill="#ffcf3a" /><path d="M28 41 42 28" stroke="#e5482d" strokeWidth="3.600" strokeLinecap="round" />
  </svg>;
}

export default function Brand() {
  return <div className="brand"><Mark />Food Relay</div>;
}
