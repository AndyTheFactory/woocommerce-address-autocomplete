There is a series of RAPID API applications that provide postal code search and address autocomplete functionality for various countries.

All have the same API structure and the same endpoints, but different base urls

- AddressPerfect German Streets API: https://addressperfect-german-streets.p.rapidapi.com
- AddressPerfect Slovak Streets API: https://addressperfect-slovak-streets.p.rapidapi.com
- AddressPerfect Dutch Streets API: https://addressperfect-dutch-streets.p.rapidapi.com
- AddressPerfect France Streets API: https://addressperfect-france-streets.p.rapidapi.com
- AddressPerfect Czech Streets API: https://addressperfect-czech-streets.p.rapidapi.com
- AddressPerfect Swiss Streets API: https://addressperfect-swiss-streets.p.rapidapi.com
- AddressPerfect Belgium Streets API: https://addressperfect-belgium-streets.p.rapidapi.com
- AddressPerfect Austrian Streets API: https://addressperfect-austrian-streets.p.rapidapi.com


We need to create a woocommerce extension that wraps these APIs and provides autocomplete and a final validation step for the user registration process.
The extension should provide a simple interface for autocompleting street names, zip codes, cities based on a query.
The package should be structured in a way that allows for easy extension to support additional countries in the future.

Use the example code provided in example.md as a reference for how to make requests to the API and handle responses.

Use the openapi/postal_search.yaml file as a reference for the API endpoints and request/response formats.

Country code and RAPID API key should be configurable in the extension settings.
