import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import "./index.css";
import App from './App.jsx'
import { waitForAppStyles } from "./utils/appReady.js";

async function boot() {
  try {
    await waitForAppStyles();
  } catch (error) {
    console.error(error);
    return;
  }

  createRoot(document.getElementById('root')).render(
    <StrictMode>
      <App />
    </StrictMode>,
  )
}

boot();
