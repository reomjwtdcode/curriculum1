# CAIS Technical Standard  
Tech Stack  
* Laravel 10  
* Vanilla.js  
* Bootstrap  
* Tailwind  
* Git/Github  
* MySql  
  
## Laravel Standard  
### Code Style  
* PSR-12 Standards  
* Apply **SOLID** Principles  
### Architecture  
* Factory Method to almost all controllers keeping it thin.  
* Business Logic in **Services** allowable methods for various roles. Reduce redundant Auth checking in Routes.  
* Use Data Transfer Objects (DTOs) to pass structured data between layers (e.g., Controller → Service → Repository)  
* API Responses via **API Resources** for consistency  
* External (public folder, not resources) **JavaScripting** files for lazy loading.  
* Design varies from user session.   
    * Bootstrap for RIC/RA  
    * Tailwind for Students/Faculty  
* As much as possible, Promise-based AJAX queries. (LiveWire too heavy)  
  
### Migrations  
*   
### Testing  
* TTD  
### Security  
* SQL injection: Use Eloquent/Query Builder parameter binding. If raw SQL is unavoidable (e.g., complex reports), still use parameter binding.  
* File uploads: validate mime + extension, sanitize filenames, correct disk (public vs private)  
* Rate limiting on critical endpoints (auth, password reset, API)  
* Mass assignment: $fillable (not $guarded = []) on every Model  
* Use Gates and Policies for authorization and access control.  
*   
### Naming conventions  
* Pascal Case - most names  
* Snake Case - names for method file names, generated output  
* One component per file; Filename matches methodname of the file.  
###   
### Code Style & Performance  
* Prevent the use or reduce using Livewire  
* Avoid deeply nested controllers  
###   
