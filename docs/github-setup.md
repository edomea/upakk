# Nuovo account GitHub e repository pubblico

1. Crea l'account o l'organizzazione GitHub (es. `upakk`) con email del progetto e autenticazione a due fattori attiva.
2. Crea il repository **pubblico** `upakk`, vuoto (senza README, licenza o .gitignore).
3. Collega il repository alla sessione di Claude oppure carica il contenuto dello ZIP:
   ```sh
   git init -b main && git add -A && git commit -m "UPAKK 0.1.0"
   git remote add origin https://github.com/<account>/upakk.git
   git push -u origin main
   ```
4. Settings → Branches: proteggi `main` (pull request e CI verde obbligatori).
5. Settings → Environments: crea `staging` con i secrets FTPS dello staging quando si aggiungerà il workflow di deploy. Mai secrets nel codice: il repository è pubblico.
6. Scegli la licenza (pubblico non vuol dire open source: senza licenza il codice resta di Trasys S.r.l. ma è visibile).
